<?php

namespace App\Controller;

use App\Entity\LibrarySite;
use App\Entity\Work;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    #[Route('/catalogue', name: 'app_catalogue')]
    public function index(Request $request, WorkRepository $repository): Response
    {
        $search = trim($request->query->get('q', ''));

        $qb = $repository->createQueryBuilder('w')
            ->leftJoin('w.workContributors', 'wc')
            ->leftJoin('wc.contributor', 'c')
            ->addSelect('wc', 'c')
            ->distinct()
            ->orderBy('w.title', 'ASC')
            ->setMaxResults(60);

        if ($search !== '') {
            $qb->andWhere(
                'LOWER(w.title) LIKE :term
                OR LOWER(w.subtitle) LIKE :term
                OR LOWER(w.description) LIKE :term
                OR LOWER(w.documentType) LIKE :term
                OR LOWER(CONCAT(c.firstName, \' \', c.lastName)) LIKE :term'
            )->setParameter('term', '%' . mb_strtolower($search) . '%');
        }

        $works = $qb->getQuery()->getResult();

        return $this->render('home/index.html.twig', [
            'works' => $works,
            'search' => $search,
        ]);
    }

    #[Route('/ouvrage/{id}', name: 'app_work_show', requirements: ['id' => '\d+'])]
    public function show(Work $work, EntityManagerInterface $em): Response
    {
        return $this->render('home/show.html.twig', [
            'work' => $work,
            'sites' => $em->getRepository(LibrarySite::class)->findBy(['isActive' => true], ['name' => 'ASC']),
        ]);
    }
}