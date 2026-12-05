<?php

namespace App\Controller;

use App\Entity\Copy;
use App\Entity\Fine;
use App\Entity\InterSiteTransfer;
use App\Entity\LibrarySite;
use App\Entity\Reservation;
use App\Service\LoanManager;
use App\Service\TransferManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Amendes et transferts entre médiathèques, côté bibliothécaire.
 * Toutes les règles sont dans LoanManager et TransferManager.
 */
#[Route('/bibliothecaire')]
#[IsGranted('ROLE_LIBRARIAN')]
class LibrarianCirculationController extends AbstractController
{
    #[Route('/amendes', name: 'librarian_fines', methods: ['GET'])]
    public function fines(EntityManagerInterface $em): Response
    {
        $unpaid = $em->getRepository(Fine::class)->findBy(['status' => 'IMPAYEE'], ['issuedAt' => 'ASC']);
        $recentlyPaid = $em->getRepository(Fine::class)->findBy(['status' => 'PAYEE'], ['paidAt' => 'DESC'], 10);

        $total = array_sum(array_map(static fn (Fine $fine): float => (float) $fine->getAmount(), $unpaid));

        return $this->render('librarian/fines.html.twig', [
            'unpaid' => $unpaid,
            'recentlyPaid' => $recentlyPaid,
            'unpaidTotal' => $total,
        ]);
    }

    #[Route('/amende/{id}/payer', name: 'librarian_pay_fine', methods: ['POST'])]
    public function payFine(Fine $fine, Request $request, LoanManager $loanManager): Response
    {
        $this->checkToken('pay_fine_' . $fine->getId(), $request);

        try {
            $loanManager->payFine($fine);
            $this->addFlash('success', sprintf('Amende de %s DH encaissée.', number_format((float) $fine->getAmount(), 2, ',', ' ')));
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_fines');
    }

    #[Route('/transferts', name: 'librarian_transfers', methods: ['GET'])]
    public function transfers(EntityManagerInterface $em, TransferManager $transferManager): Response
    {
        $open = $em->getRepository(InterSiteTransfer::class)->findBy(
            ['status' => ['DEMANDE', 'EN_TRANSIT']],
            ['requestedAt' => 'ASC']
        );
        $done = $em->getRepository(InterSiteTransfer::class)->findBy(
            ['status' => ['RECU', 'ANNULE']],
            ['requestedAt' => 'DESC'],
            10
        );
        $sites = $em->getRepository(LibrarySite::class)->findBy(['isActive' => true], ['name' => 'ASC']);

        return $this->render('librarian/transfers.html.twig', [
            'open' => $open,
            'done' => $done,
            'sites' => $sites,
            'suggestions' => $this->buildSuggestions($em, $transferManager),
        ]);
    }

    #[Route('/transfert/nouveau', name: 'librarian_request_transfer', methods: ['POST'])]
    public function requestTransfer(Request $request, EntityManagerInterface $em, TransferManager $transferManager): Response
    {
        $this->checkToken('request_transfer', $request);

        $copy = $em->getRepository(Copy::class)->findOneBy([
            'inventorycode' => trim((string) $request->request->get('inventory_code', '')),
        ]);
        $destination = $em->getRepository(LibrarySite::class)->find((int) $request->request->get('destination'));

        if ($copy === null) {
            $this->addFlash('danger', 'Aucun exemplaire avec ce code d\'inventaire.');
        } elseif ($destination === null) {
            $this->addFlash('danger', 'Médiathèque de destination invalide.');
        } else {
            try {
                $transferManager->request($copy, $destination);
                $this->addFlash('success', sprintf(
                    'Transfert de %s vers %s demandé.',
                    $copy->getInventorycode(),
                    $destination->getName()
                ));
            } catch (\LogicException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->redirectToRoute('librarian_transfers');
    }

    #[Route('/transfert/{id}/{action}', name: 'librarian_transfer_action', requirements: ['action' => 'expedier|receptionner|annuler'], methods: ['POST'])]
    public function transferAction(
        InterSiteTransfer $transfer,
        string $action,
        Request $request,
        TransferManager $transferManager
    ): Response {
        $this->checkToken('transfer_' . $transfer->getId(), $request);

        try {
            $message = match ($action) {
                'expedier' => 'Exemplaire expédié : il est maintenant en transit.',
                'receptionner' => 'Exemplaire réceptionné et remis en circulation.',
                'annuler' => 'Demande de transfert annulée.',
            };

            match ($action) {
                'expedier' => $transferManager->ship($transfer),
                'receptionner' => $transferManager->receive($transfer),
                'annuler' => $transferManager->cancel($transfer),
            };

            $this->addFlash('success', $message);
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_transfers');
    }

    private function checkToken(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    /**
     * Réservations notifiées dont le site de retrait n'a aucun exemplaire
     * disponible ni en route : on propose un exemplaire disponible ailleurs.
     *
     * @return list<array{reservation: Reservation, copy: Copy}>
     */
    private function buildSuggestions(EntityManagerInterface $em, TransferManager $transferManager): array
    {
        $now = new \DateTimeImmutable();
        $suggestions = [];

        foreach ($em->getRepository(Reservation::class)->findBy(['status' => 'NOTIFIEE'], ['notifiedAt' => 'ASC']) as $reservation) {
            $edition = $reservation->getEdition();
            $pickup = $reservation->getPickupSite();

            if ($edition === null || $pickup === null || ($reservation->getExpiresAt() !== null && $reservation->getExpiresAt() <= $now)) {
                continue;
            }

            $readyOnSite = false;
            $candidate = null;

            foreach ($edition->getCopies() as $copy) {
                $open = $transferManager->findOpenTransfer($copy);

                if ($copy->getLibrarySite() === $pickup && $copy->getStatus() === 'DISPONIBLE') {
                    $readyOnSite = true;
                    break;
                }

                if ($open !== null && $open->getDestinationSite() === $pickup) {
                    $readyOnSite = true;
                    break;
                }

                if ($candidate === null && $open === null && $copy->getStatus() === 'DISPONIBLE') {
                    $candidate = $copy;
                }
            }

            if (!$readyOnSite && $candidate !== null) {
                $suggestions[] = ['reservation' => $reservation, 'copy' => $candidate];
            }
        }

        return $suggestions;
    }
}
