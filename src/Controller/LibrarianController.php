<?php

namespace App\Controller;

use App\Entity\Loan;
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
                $loan->getDueDate() !== null && $loan->getDueDate() < $today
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
}