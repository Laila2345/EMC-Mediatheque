<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MemberController extends AbstractController
{
    #[Route('/mon-espace', name: 'app_member_dashboard')]
    #[IsGranted('ROLE_MEMBER')]
    public function dashboard(): Response
    {
        $user = $this->getUser();

        if (!$user instanceof User || !$user->getMember()) {
            throw $this->createAccessDeniedException('Aucun profil membre associé à ce compte.');
        }

        $member = $user->getMember();

        return $this->render('member/dashboard.html.twig', [
            'member' => $member,
            'loans' => $member->getLoans(),
            'reservations' => $member->getReservations(),
            'subscriptions' => $member->getSubscriptions(),
        ]);
    }
}