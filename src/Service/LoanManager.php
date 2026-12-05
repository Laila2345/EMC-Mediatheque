<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class LoanManager
{
    public function __construct(private EntityManagerInterface $em)
    {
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
        $copy->setStatus('DISPONIBLE');

        $this->em->flush();

        $edition = $copy->getEdition();

        if ($edition !== null) {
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
}
