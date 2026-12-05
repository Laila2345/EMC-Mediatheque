<?php

namespace App\Controller;

use App\Entity\Copy;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Service\LoanManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bibliothecaire')]
#[IsGranted('ROLE_LIBRARIAN')]
class LibrarianController extends AbstractController
{
    #[Route('', name: 'librarian_dashboard', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $loans = $em->getRepository(Loan::class)->findBy(
            ['status' => ['EN_COURS', 'EN_RETARD']],
            ['dueDate' => 'ASC']
        );

        $today = new \DateTimeImmutable('today');

        $overdueLoans = array_filter(
            $loans,
            static fn (Loan $loan): bool =>
                $loan->getStatus() === 'EN_RETARD'
                || ($loan->getDueDate() !== null && $loan->getDueDate() < $today)
        );

        $reservations = $em->getRepository(Reservation::class)->findBy(
            ['status' => ['EN_ATTENTE', 'NOTIFIEE']],
            ['createdAt' => 'ASC']
        );

        return $this->render('librarian/index.html.twig', [
            'loans' => $loans,
            'overdueLoans' => $overdueLoans,
            'reservations' => $reservations,
            'activeLoansCount' => count($loans),
            'overdueCount' => count($overdueLoans),
            'reservationsCount' => count($reservations),
            'unpaidFinesCount' => $em->getRepository(Fine::class)->count(['status' => 'IMPAYEE']),
        ]);
    }

    #[Route('/emprunt/{id}/retour', name: 'librarian_return_loan', methods: ['POST'])]
    public function returnLoan(
        Loan $loan,
        Request $request,
        LoanManager $loanManager
    ): Response {
        if (!$this->isCsrfTokenValid(
            'return_loan_' . $loan->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        try {
            $loanManager->returnLoan($loan);

            if ($loan->getFine() !== null) {
                $this->addFlash(
                    'warning',
                    'Retour enregistré. Une amende de ' . $loan->getFine()->getAmount() . ' DH a été générée.'
                );
            } else {
                $this->addFlash('success', 'Retour enregistré sans amende.');
            }
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_dashboard');
    }

    /**
     * Nouvel emprunt saisi au comptoir : passe obligatoirement par LoanManager,
     * qui applique toutes les règles (abonnement, limite, disponibilité,
     * file d'attente, verrou contre les prêts simultanés).
     */
    #[Route('/emprunt/nouveau', name: 'librarian_new_loan', methods: ['GET', 'POST'])]
    public function newLoan(
        Request $request,
        EntityManagerInterface $em,
        LoanManager $loanManager
    ): Response {
        $memberNumber = trim((string) $request->request->get('member_number', ''));
        $inventoryCode = trim((string) $request->request->get('inventory_code', ''));

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('new_loan', $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
            }

            $member = $em->getRepository(Member::class)->findOneBy(['memberNumber' => $memberNumber]);
            $copy = $em->getRepository(Copy::class)->findOneBy(['inventorycode' => $inventoryCode]);

            if ($member === null) {
                $this->addFlash('danger', 'Aucun adhérent avec le numéro « ' . $memberNumber . ' ».');
            } elseif ($copy === null) {
                $this->addFlash('danger', 'Aucun exemplaire avec le code « ' . $inventoryCode . ' ».');
            } else {
                try {
                    $loan = $loanManager->createLoan($member, $copy);
                    $this->addFlash(
                        'success',
                        sprintf(
                            'Emprunt enregistré pour %s %s, à rendre le %s.',
                            $member->getFirstName(),
                            $member->getLastName(),
                            $loan->getDueDate()?->format('d/m/Y')
                        )
                    );

                    return $this->redirectToRoute('librarian_dashboard');
                } catch (\LogicException $exception) {
                    $this->addFlash('danger', $exception->getMessage());
                }
            }
        }

        return $this->render('librarian/new_loan.html.twig', [
            'member_number' => $memberNumber,
            'inventory_code' => $inventoryCode,
        ]);
    }

    #[Route('/emprunt/{id}/prolonger', name: 'librarian_renew_loan', methods: ['POST'])]
    public function renewLoan(
        Loan $loan,
        Request $request,
        LoanManager $loanManager
    ): Response {
        if (!$this->isCsrfTokenValid('renew_loan_' . $loan->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        try {
            $loanManager->renewLoan($loan);
            $this->addFlash(
                'success',
                'Emprunt prolongé jusqu\'au ' . $loan->getDueDate()?->format('d/m/Y') . '.'
            );
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_dashboard');
    }

    #[Route('/exemplaire/{id}/indisponible', name: 'librarian_copy_unavailable', methods: ['POST'])]
    public function markCopyUnavailable(
        Copy $copy,
        Request $request,
        LoanManager $loanManager
    ): Response {
        if (!$this->isCsrfTokenValid('copy_unavailable_' . $copy->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $reason = (string) $request->request->get('reason', '');

        try {
            $loanManager->markCopyUnavailable($copy, $reason);
            $this->addFlash(
                'warning',
                sprintf(
                    'Exemplaire %s déclaré %s.',
                    $copy->getInventorycode(),
                    $reason === 'PERDU' ? 'perdu' : 'abîmé'
                )
            );
        } catch (\InvalidArgumentException|\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_dashboard');
    }
}
