<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\InterSiteTransfer;
use App\Entity\LibrarySite;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transferts d'exemplaires entre médiathèques.
 *
 * Cycle : DEMANDE → EN_TRANSIT (exemplaire expédié, il ne peut plus être prêté)
 * → RECU (l'exemplaire rejoint le site de destination et redevient disponible).
 * Une demande non expédiée peut être annulée (ANNULE).
 */
class TransferManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private LoanManager $loanManager,
    ) {
    }

    public function request(Copy $copy, LibrarySite $destination, ?\DateTimeImmutable $date = null): InterSiteTransfer
    {
        $date ??= new \DateTimeImmutable();
        $source = $copy->getLibrarySite();

        if ($source === null) {
            throw new \LogicException('Cet exemplaire n\'est rattaché à aucune médiathèque.');
        }

        if ($source === $destination) {
            throw new \LogicException('L\'exemplaire est déjà dans cette médiathèque.');
        }

        if (!$destination->isActive()) {
            throw new \LogicException('La médiathèque de destination est fermée.');
        }

        if ($copy->getStatus() !== 'DISPONIBLE') {
            throw new \LogicException('Seul un exemplaire disponible peut être transféré.');
        }

        if ($this->findOpenTransfer($copy) !== null) {
            throw new \LogicException('Un transfert est déjà en cours pour cet exemplaire.');
        }

        $transfer = (new InterSiteTransfer())
            ->setRequestedAt($date)
            ->setStatus('DEMANDE')
            ->setCopy($copy)
            ->setSourceSite($source)
            ->setDestinationSite($destination);

        $copy->addInterSiteTransfer($transfer);
        $this->em->persist($transfer);
        $this->em->flush();

        return $transfer;
    }

    public function ship(InterSiteTransfer $transfer, ?\DateTimeImmutable $date = null): InterSiteTransfer
    {
        $date ??= new \DateTimeImmutable();
        $copy = $transfer->getCopy();

        if ($transfer->getStatus() !== 'DEMANDE') {
            throw new \LogicException('Seule une demande de transfert peut être expédiée.');
        }

        if ($copy === null || $copy->getStatus() !== 'DISPONIBLE') {
            throw new \LogicException('L\'exemplaire n\'est plus disponible : il ne peut pas être expédié.');
        }

        $transfer->setStatus('EN_TRANSIT')->setShippedAt($date);
        $copy->setStatus('EN_TRANSIT');
        $this->em->flush();

        return $transfer;
    }

    public function receive(InterSiteTransfer $transfer, ?\DateTimeImmutable $date = null): InterSiteTransfer
    {
        $date ??= new \DateTimeImmutable();
        $copy = $transfer->getCopy();
        $destination = $transfer->getDestinationSite();

        if ($transfer->getStatus() !== 'EN_TRANSIT' || $copy === null || $destination === null) {
            throw new \LogicException('Seul un transfert expédié peut être réceptionné.');
        }

        $transfer->setStatus('RECU')->setReceivedAt($date);
        $copy->setLibrarySite($destination);
        $copy->setStatus('DISPONIBLE');
        $this->em->flush();

        // L'exemplaire revient en circulation : il sert la file de réservations.
        if ($copy->getEdition() !== null) {
            $this->loanManager->notifyNextReservation($copy->getEdition(), $date);
        }

        return $transfer;
    }

    public function cancel(InterSiteTransfer $transfer): InterSiteTransfer
    {
        if ($transfer->getStatus() !== 'DEMANDE') {
            throw new \LogicException('Un transfert déjà expédié ne peut plus être annulé.');
        }

        $transfer->setStatus('ANNULE');
        $this->em->flush();

        return $transfer;
    }

    public function findOpenTransfer(Copy $copy): ?InterSiteTransfer
    {
        foreach ($copy->getInterSiteTransfers() as $transfer) {
            if (in_array($transfer->getStatus(), ['DEMANDE', 'EN_TRANSIT'], true)) {
                return $transfer;
            }
        }

        return null;
    }
}
