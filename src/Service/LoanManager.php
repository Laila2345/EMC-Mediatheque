<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\LibrarySite;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class LoanManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private ?ReservationNotifier $notifier = null,
    ) {
    }

    private function getActiveSubscription(Member $member, \DateTimeImmutable $date): ?Subscription
    {
        foreach ($member->getSubscriptions() as $subscription) {
            $plan = $subscription->getPlan();

            if (
                $subscription->getStatus() === 'ACTIVE'
                && $subscription->getStartDate() <= $date
                && $subscription->getEndDate() >= $date
                && $plan !== null
                && $plan->isActive()
            ) {
                return $subscription;
            }
        }

        return null;
    }

    public function createLoan(Member $member, Copy $copy, ?\DateTimeImmutable $date = null): Loan
    {
        $date ??= new \DateTimeImmutable();

        if (!$member->isActive()) {
            throw new \LogicException('Le membre est inactif.');
        }

        if ($copy->getStatus() !== 'DISPONIBLE') {
            throw new \LogicException('Exemplaire indisponible.');
        }

        $subscription = $this->getActiveSubscription($member, $date);

        if ($subscription === null) {
            throw new \LogicException('Aucun abonnement valide.');
        }

        $plan = $subscription->getPlan();
        $activeLoans = 0;

        foreach ($member->getLoans() as $existingLoan) {
            if (in_array($existingLoan->getStatus(), ['EN_COURS', 'EN_RETARD'], true)) {
                $activeLoans++;
            }
        }

        if ($activeLoans >= $plan->getMaxLoans()) {
            throw new \LogicException('Limite d’emprunts atteinte.');
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            // Verrou pessimiste (SELECT ... FOR UPDATE) sur l'exemplaire, puis relecture
            // de son état en base : si deux prêts du même exemplaire arrivent en même
            // temps, le second attend la fin du premier et voit alors le statut LOUE.
            // La vérification faite plus haut sur l'objet en mémoire ne suffit pas :
            // elle peut porter sur un état périmé.
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);

            if ($copy->getStatus() !== 'DISPONIBLE') {
                throw new \LogicException('Exemplaire indisponible.');
            }

            if ($copy->getEdition() !== null) {
                $this->applyReservationPriority($member, $copy->getEdition(), $date);
            }

            $loan = new Loan();
            $loan->setLoanDate($date);
            $loan->setDueDate($date->modify('+' . $plan->getLoanDurationDays() . ' days'));
            $loan->setReturnDate(null);
            $loan->setStatus('EN_COURS');
            $loan->setRenewalCount(0);
            $loan->setMember($member);
            $loan->setCopy($copy);

            $copy->setStatus('LOUE');

            $this->em->persist($loan);
            $this->em->flush();
            $connection->commit();

            return $loan;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * File d'attente : un exemplaire rendu est mis de côté pendant 48 h pour le
     * réservant notifié. Tant qu'il n'y a pas plus d'exemplaires disponibles que de
     * réservations notifiées par d'autres adhérents, l'emprunt est refusé.
     * Si l'emprunteur est lui-même le réservant notifié, sa réservation est honorée.
     * Les réservations sont relues en base, dans la transaction de l'emprunt.
     */
    private function applyReservationPriority(Member $member, Edition $edition, \DateTimeImmutable $date): void
    {
        $notifiedReservations = $this->em->getRepository(Reservation::class)->findBy([
            'edition' => $edition,
            'status' => 'NOTIFIEE',
        ]);

        $heldForOthers = 0;
        $ownReservation = null;

        foreach ($notifiedReservations as $reservation) {
            if ($reservation->getExpiresAt() !== null && $reservation->getExpiresAt() <= $date) {
                continue;
            }

            if ($reservation->getMember()?->getId() === $member->getId()) {
                $ownReservation = $reservation;
                continue;
            }

            $heldForOthers++;
        }

        if ($heldForOthers > 0) {
            $availableCopies = $this->em->getRepository(Copy::class)->count([
                'edition' => $edition,
                'status' => 'DISPONIBLE',
            ]);

            if ($availableCopies <= $heldForOthers) {
                throw new \LogicException('Exemplaire mis de côté pour l\'adhérent qui l\'a réservé.');
            }
        }

        $ownReservation?->setStatus('HONOREE');
    }

    /**
     * Réservation d'une édition par un adhérent, avec choix du site de retrait
     * (décision 2 : la réservation intersite est autorisée).
     */
    public function reserve(
        Member $member,
        Edition $edition,
        LibrarySite $pickupSite,
        ?\DateTimeImmutable $date = null
    ): Reservation {
        $date ??= new \DateTimeImmutable();

        if (!$member->isActive()) {
            throw new \LogicException('Le membre est inactif.');
        }

        if ($this->getActiveSubscription($member, $date) === null) {
            throw new \LogicException('Aucun abonnement valide.');
        }

        foreach ($member->getReservations() as $existing) {
            if (
                $existing->getEdition() === $edition
                && in_array($existing->getStatus(), ['EN_ATTENTE', 'NOTIFIEE'], true)
            ) {
                throw new \LogicException('Vous avez déjà une réservation en cours pour cette édition.');
            }
        }

        foreach ($member->getLoans() as $loan) {
            if (
                in_array($loan->getStatus(), ['EN_COURS', 'EN_RETARD'], true)
                && $loan->getCopy()?->getEdition() === $edition
            ) {
                throw new \LogicException('Vous empruntez déjà un exemplaire de cette édition.');
            }
        }

        $reservation = (new Reservation())
            ->setCreatedAt($date)
            ->setStatus('EN_ATTENTE')
            ->setMember($member)
            ->setEdition($edition)
            ->setPickupSite($pickupSite);

        $member->addReservation($reservation);
        $edition->addReservation($reservation);

        $this->em->persist($reservation);
        $this->em->flush();

        // Un exemplaire est déjà disponible : le premier de la file est notifié tout de suite.
        $availableCopies = $this->em->getRepository(Copy::class)->count([
            'edition' => $edition,
            'status' => 'DISPONIBLE',
        ]);

        if ($availableCopies > 0) {
            $this->fillHolds($edition, $availableCopies, $date);
        }

        return $reservation;
    }

    public function cancelReservation(Reservation $reservation, Member $member, ?\DateTimeImmutable $date = null): Reservation
    {
        $date ??= new \DateTimeImmutable();

        if ($reservation->getMember() !== $member) {
            throw new \LogicException('Cette réservation ne vous appartient pas.');
        }

        $previousStatus = $reservation->getStatus();

        if (!in_array($previousStatus, ['EN_ATTENTE', 'NOTIFIEE'], true)) {
            throw new \LogicException('Cette réservation ne peut plus être annulée.');
        }

        $reservation->setStatus('ANNULEE');
        $this->em->flush();

        // L'exemplaire mis de côté est libéré : on notifie le suivant de la file.
        if ($previousStatus === 'NOTIFIEE' && $reservation->getEdition() !== null) {
            $this->notifyNextReservation($reservation->getEdition(), $date);
        }

        return $reservation;
    }

    public function renewLoan(Loan $loan, ?\DateTimeImmutable $date = null): Loan
    {
        $date ??= new \DateTimeImmutable();

        if ($loan->getStatus() !== 'EN_COURS') {
            throw new \LogicException('Emprunt non renouvelable.');
        }

        $member = $loan->getMember();

        if ($member === null || !$member->isActive()) {
            throw new \LogicException('Membre invalide ou inactif.');
        }

        $subscription = $this->getActiveSubscription($member, $date);

        if ($subscription === null) {
            throw new \LogicException('Abonnement invalide.');
        }

        $plan = $subscription->getPlan();

        if ($plan->getMaxRenewals() === 0) {
            throw new \LogicException(sprintf('La formule « %s » ne permet pas de renouvellement.', $plan->getName()));
        }

        if ($loan->getRenewalCount() >= $plan->getMaxRenewals()) {
            throw new \LogicException('Nombre maximal de renouvellements atteint.');
        }

        $copy = $loan->getCopy();

        if ($copy === null || $copy->getEdition() === null) {
            throw new \LogicException('Exemplaire introuvable.');
        }

        if ($copy->getStatus() !== 'LOUE') {
            throw new \LogicException('Renouvellement impossible : exemplaire indisponible.');
        }

        foreach ($copy->getEdition()->getReservations() as $reservation) {
            if (in_array($reservation->getStatus(), ['EN_ATTENTE', 'NOTIFIEE'], true)) {
                throw new \LogicException('Réservation en attente : renouvellement refusé.');
            }
        }

        $dueDate = $loan->getDueDate();

        if ($dueDate === null) {
            throw new \LogicException('Date de retour manquante.');
        }

        $loan->setDueDate($dueDate->modify('+' . $plan->getLoanDurationDays() . ' days'));
        $loan->setRenewalCount($loan->getRenewalCount() + 1);

        $this->em->flush();

        return $loan;
    }

    /**
     * Met de côté autant d'exemplaires qu'il y en a de disponibles : les
     * réservations en attente sont notifiées dans l'ordre d'arrivée, tant que
     * le nombre de mises de côté en cours reste inférieur au nombre d'exemplaires
     * disponibles.
     */
    private function fillHolds(Edition $edition, int $availableCopies, \DateTimeImmutable $date): void
    {
        $reservations = $edition->getReservations()->toArray();

        usort($reservations, static fn (Reservation $a, Reservation $b): int =>
            ($a->getCreatedAt()?->getTimestamp() ?? 0) <=> ($b->getCreatedAt()?->getTimestamp() ?? 0));

        $activeHolds = 0;

        foreach ($reservations as $reservation) {
            if ($reservation->getStatus() !== 'NOTIFIEE') {
                continue;
            }

            if ($reservation->getExpiresAt() !== null && $reservation->getExpiresAt() <= $date) {
                $reservation->setStatus('EXPIREE');
            } else {
                $activeHolds++;
            }
        }

        $notified = [];

        foreach ($reservations as $reservation) {
            if ($activeHolds >= $availableCopies) {
                break;
            }

            if ($reservation->getStatus() === 'EN_ATTENTE') {
                $reservation
                    ->setStatus('NOTIFIEE')
                    ->setNotifiedAt($date)
                    ->setExpiresAt($date->modify('+48 hours'));
                $notified[] = $reservation;
                $activeHolds++;
            }
        }

        $this->em->flush();

        foreach ($notified as $reservation) {
            $this->notifier?->notifyAvailable($reservation);
        }
    }

    public function notifyNextReservation(Edition $edition, ?\DateTimeImmutable $date = null): ?Reservation
    {
        $date ??= new \DateTimeImmutable();
        $reservations = $edition->getReservations()->toArray();

        usort($reservations, static function (Reservation $a, Reservation $b): int {
            return ($a->getCreatedAt()?->getTimestamp() ?? 0)
                <=> ($b->getCreatedAt()?->getTimestamp() ?? 0);
        });

        foreach ($reservations as $reservation) {
            if (
                $reservation->getStatus() === 'NOTIFIEE'
                && $reservation->getExpiresAt() !== null
                && $reservation->getExpiresAt() > $date
            ) {
                return $reservation;
            }

            if (
                $reservation->getStatus() === 'NOTIFIEE'
                && $reservation->getExpiresAt() !== null
                && $reservation->getExpiresAt() <= $date
            ) {
                $reservation->setStatus('EXPIREE');
            }
        }

        foreach ($reservations as $reservation) {
            if ($reservation->getStatus() === 'EN_ATTENTE') {
                $reservation
                    ->setStatus('NOTIFIEE')
                    ->setNotifiedAt($date)
                    ->setExpiresAt($date->modify('+48 hours'));

                $this->em->flush();
                $this->notifier?->notifyAvailable($reservation);

                return $reservation;
            }
        }

        $this->em->flush();

        return null;
    }

    public function returnLoan(Loan $loan, ?\DateTimeImmutable $date = null): Loan
    {
        $date ??= new \DateTimeImmutable();

        if (!in_array($loan->getStatus(), ['EN_COURS', 'EN_RETARD'], true)) {
            throw new \LogicException('Cet emprunt est déjà clôturé ou invalide.');
        }

        $member = $loan->getMember();
        $copy = $loan->getCopy();
        $dueDate = $loan->getDueDate();

        if ($member === null || $copy === null || $dueDate === null) {
            throw new \LogicException('Données de prêt incomplètes.');
        }

        if ($loan->getFine() !== null) {
            throw new \LogicException('Une amende existe déjà pour cet emprunt.');
        }

        $loanDate = $loan->getLoanDate() ?? $date;
        $subscription = $this->getActiveSubscription($member, $loanDate);

        if ($subscription === null) {
            throw new \LogicException('Abonnement du membre introuvable pour cet emprunt.');
        }

        $daysLate = 0;

        if ($date->setTime(0, 0) > $dueDate->setTime(0, 0)) {
            $daysLate = (int) $dueDate->setTime(0, 0)
                ->diff($date->setTime(0, 0))->days;
        }

        if ($daysLate > 0) {
            $dailyRate = (float) $subscription->getPlan()->getDailyFineAmount();
            $amount = $daysLate * $dailyRate;

            $fine = (new Fine())
                ->setAmount(number_format($amount, 2, '.', ''))
                ->setReason('RETARD')
                ->setStatus('IMPAYEE')
                ->setIssuedAt($date)
                ->setLoan($loan);

            $loan->setFine($fine);
            $this->em->persist($fine);
        }

        $loan->setReturnDate($date);
        $loan->setStatus('RETOURNE');

        // Un exemplaire déclaré perdu ou abîmé pendant l'emprunt garde ce statut :
        // il ne redevient pas disponible et ne sert pas la file de réservations.
        $copyBackInCirculation = $copy->getStatus() === 'LOUE';

        if ($copyBackInCirculation) {
            $copy->setStatus('DISPONIBLE');
        }

        $this->em->flush();

        $edition = $copy->getEdition();

        if ($copyBackInCirculation && $edition !== null) {
            $this->notifyNextReservation($edition, $date);
        }

        return $loan;
    }

    public function markCopyUnavailable(Copy $copy, string $reason): Copy
    {
        if (!in_array($reason, ['PERDU', 'ENDOMMAGE'], true)) {
            throw new \InvalidArgumentException('Motif invalide.');
        }

        if (!in_array($copy->getStatus(), ['DISPONIBLE', 'LOUE'], true)) {
            throw new \LogicException('État actuel de l’exemplaire incompatible.');
        }

        $copy->setStatus($reason);

        if ($reason === 'ENDOMMAGE') {
            $copy->setPhysicalCondition('ENDOMMAGE');
        }

        $this->em->flush();

        return $copy;
    }

    /**
     * Encaissement d'une amende au comptoir.
     */
    public function payFine(Fine $fine, ?\DateTimeImmutable $date = null): Fine
    {
        $date ??= new \DateTimeImmutable();

        if ($fine->getStatus() !== 'IMPAYEE') {
            throw new \LogicException('Cette amende est déjà réglée.');
        }

        $fine->setStatus('PAYEE');
        $fine->setPaidAt($date);
        $this->em->flush();

        return $fine;
    }

    /**
     * Tâche quotidienne : les emprunts dont la date limite est passée passent
     * « en retard ». Renvoie le nombre d'emprunts mis à jour.
     */
    public function markOverdueLoans(?\DateTimeImmutable $date = null): int
    {
        $today = ($date ?? new \DateTimeImmutable())->setTime(0, 0);
        $updated = 0;

        foreach ($this->em->getRepository(Loan::class)->findBy(['status' => 'EN_COURS']) as $loan) {
            if ($loan->getDueDate() !== null && $loan->getDueDate()->setTime(0, 0) < $today) {
                $loan->setStatus('EN_RETARD');
                $updated++;
            }
        }

        $this->em->flush();

        return $updated;
    }

    /**
     * Tâche planifiée : les mises de côté de 48 h dépassées expirent, et chaque
     * exemplaire disponible est proposé au réservant suivant de la file.
     * Renvoie le nombre de réservations expirées.
     */
    public function expireHolds(?\DateTimeImmutable $date = null): int
    {
        $date ??= new \DateTimeImmutable();
        $expired = 0;
        $editions = [];

        foreach ($this->em->getRepository(Reservation::class)->findBy(['status' => 'NOTIFIEE']) as $reservation) {
            if ($reservation->getExpiresAt() !== null && $reservation->getExpiresAt() <= $date) {
                $reservation->setStatus('EXPIREE');
                $expired++;

                $edition = $reservation->getEdition();
                if ($edition !== null) {
                    $editions[spl_object_id($edition)] = $edition;
                }
            }
        }

        $this->em->flush();

        // Les éditions qui ont une file d'attente sont aussi vérifiées : un exemplaire
        // redevenu disponible (retour, transfert reçu) est ainsi toujours proposé.
        foreach ($this->em->getRepository(Reservation::class)->findBy(['status' => 'EN_ATTENTE']) as $waiting) {
            $edition = $waiting->getEdition();
            if ($edition !== null) {
                $editions[spl_object_id($edition)] = $edition;
            }
        }

        foreach ($editions as $edition) {
            $available = $this->em->getRepository(Copy::class)->count([
                'edition' => $edition,
                'status' => 'DISPONIBLE',
            ]);

            if ($available > 0) {
                $this->fillHolds($edition, $available, $date);
            }
        }

        return $expired;
    }
}
