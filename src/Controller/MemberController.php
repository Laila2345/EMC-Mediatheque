<?php

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\LibrarySite;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Service\LoanManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_MEMBER')]
final class MemberController extends AbstractController
{
    #[Route('/mon-espace', name: 'app_member_dashboard')]
    public function dashboard(): Response
    {
        $member = $this->getCurrentMember();

        return $this->render('member/dashboard.html.twig', [
            'member' => $member,
            'loans' => $member->getLoans()->toArray(),
            'reservations' => $member->getReservations()->toArray(),
            'subscriptions' => $member->getSubscriptions()->toArray(),
        ]);
    }

    /**
     * Réservation d'une édition depuis la fiche de l'ouvrage. Les règles
     * (abonnement, doublon, emprunt en cours, file d'attente) sont dans LoanManager.
     */
    #[Route('/mon-espace/reservation/edition/{id}', name: 'app_member_reserve', methods: ['POST'])]
    public function reserve(
        Edition $edition,
        Request $request,
        EntityManagerInterface $em,
        LoanManager $loanManager
    ): Response {
        if (!$this->isCsrfTokenValid('reserve_' . $edition->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $member = $this->getCurrentMember();
        $pickupSite = $em->getRepository(LibrarySite::class)->find((int) $request->request->get('pickup_site'));

        if ($pickupSite === null) {
            $this->addFlash('danger', 'Site de retrait invalide.');
        } else {
            try {
                $reservation = $loanManager->reserve($member, $edition, $pickupSite);
                $this->addFlash(
                    'success',
                    $reservation->getStatus() === 'NOTIFIEE'
                        ? 'Réservation enregistrée : un exemplaire est mis de côté pour vous pendant 48 heures.'
                        : 'Réservation enregistrée : vous êtes dans la file d\'attente.'
                );
            } catch (\LogicException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->redirectToRoute('app_member_dashboard');
    }

    #[Route('/mon-espace/reservation/{id}/annuler', name: 'app_member_cancel_reservation', methods: ['POST'])]
    public function cancelReservation(
        Reservation $reservation,
        Request $request,
        LoanManager $loanManager
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_reservation_' . $reservation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        try {
            $loanManager->cancelReservation($reservation, $this->getCurrentMember());
            $this->addFlash('success', 'Réservation annulée.');
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_member_dashboard');
    }

    private function getCurrentMember(): Member
    {
        $user = $this->getUser();

        if (!$user instanceof User || !$user->getMember()) {
            throw $this->createAccessDeniedException('Aucun profil membre associé à ce compte.');
        }

        return $user->getMember();
    }
}
