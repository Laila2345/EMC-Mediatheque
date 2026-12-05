<?php

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Entity\Edition;
use App\Entity\Copy;
use App\Entity\Member;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Fine;
use App\Controller\Admin\WorkCrudController;
use App\Controller\Admin\EditionCrudController;
use App\Controller\Admin\CopyCrudController;
use App\Controller\Admin\MemberCrudController;
use App\Controller\Admin\SubscriptionCrudController;
use App\Controller\Admin\LoanCrudController;
use App\Controller\Admin\ReservationCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    private EntityManagerInterface $em;

    #[\Symfony\Contracts\Service\Attribute\Required]
    public function setEntityManager(EntityManagerInterface $em): void
    {
        $this->em = $em;
    }

    public function index(): Response
    {
        $em = $this->em;

        $stats = [
            'works' => $em->getRepository(Work::class)->count([]),
            'editions' => $em->getRepository(Edition::class)->count([]),
            'copies' => $em->getRepository(Copy::class)->count([]),
            'availableCopies' => $em->getRepository(Copy::class)->count(['status' => 'DISPONIBLE']),
            'activeMembers' => $em->getRepository(Member::class)->count(['isActive' => true]),
            'activeLoans' => $em->getRepository(Loan::class)->count(['status' => 'EN_COURS']),
            'pendingReservations' => $em->getRepository(Reservation::class)->count(['status' => 'EN_ATTENTE']),
            'unpaidFines' => $em->getRepository(Fine::class)->count(['status' => 'IMPAYEE']),
        ];

        // Taux de rotation cumulatif : emprunts enregistrés / exemplaires
        $totalLoans = $em->getRepository(Loan::class)->count([]);
        $totalCopies = $stats['copies'];

        $rotationRate = $totalCopies > 0
            ? $totalLoans / $totalCopies
            : 0;

        // Les cinq ouvrages les plus empruntés
        $mostBorrowedWorks = $em->createQueryBuilder()
            ->select('w.id AS id', 'w.title AS title', 'COUNT(l.id) AS loanCount')
            ->from(Work::class, 'w')
            ->innerJoin('w.editions', 'e')
            ->innerJoin('e.copies', 'c')
            ->innerJoin('c.loans', 'l')
            ->groupBy('w.id')
            ->orderBy('loanCount', 'DESC')
            ->addOrderBy('w.title', 'ASC')
            ->setMaxResults(5)
            ->getQuery()
            ->getArrayResult();

        // Ouvrages n'ayant jamais été empruntés
        $subQuery = $em->createQueryBuilder()
            ->select('l2.id')
            ->from(Loan::class, 'l2')
            ->innerJoin('l2.copy', 'c2')
            ->innerJoin('c2.edition', 'e2')
            ->where('e2.work = w');

        $neverBorrowedWorks = $em->createQueryBuilder()
            ->select('w.id AS id', 'w.title AS title')
            ->from(Work::class, 'w')
            ->where('NOT EXISTS (' . $subQuery->getDQL() . ')')
            ->orderBy('w.title', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getArrayResult();

        return $this->render('admin/dashboard.html.twig', [
            'stats' => $stats,
            'rotationRate' => $rotationRate,
            'mostBorrowedWorks' => $mostBorrowedWorks,
            'neverBorrowedWorks' => $neverBorrowedWorks,
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Reseau de mediatheques');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', null);

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Oeuvres', null);
        yield MenuItem::linkTo(EditionCrudController::class, 'Editions', null);
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', null);

        yield MenuItem::section('Adherents');
        yield MenuItem::linkTo(MemberCrudController::class, 'Membres', null);
        yield MenuItem::linkTo(SubscriptionCrudController::class, 'Abonnements', null);

        yield MenuItem::section('Circulation');
        yield MenuItem::linkToUrl('Emprunts au comptoir', null, '/bibliothecaire');
        yield MenuItem::linkTo(LoanCrudController::class, 'Emprunts', null);
        yield MenuItem::linkTo(ReservationCrudController::class, 'Reservations', null);
    }
}