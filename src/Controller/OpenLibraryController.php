<?php

namespace App\Controller;

use App\Service\OpenLibraryImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bibliothecaire/import-isbn')]
#[IsGranted('ROLE_LIBRARIAN')]
class OpenLibraryController extends AbstractController
{
    #[Route('', name: 'librarian_import_isbn', methods: ['GET', 'POST'])]
    public function index(Request $request, OpenLibraryImporter $importer): Response
    {
        $results = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('import_isbn', $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
            }

            $raw = (string) $request->request->get('isbns', '');
            $isbns = preg_split('/[\r\n,;]+/', $raw);
            $isbns = array_values(array_unique(array_filter(array_map('trim', $isbns))));

            if (count($isbns) === 0) {
                $this->addFlash('warning', 'Saisis au moins un ISBN.');
            } elseif (count($isbns) > 20) {
                $this->addFlash('warning', 'Maximum 20 ISBN par import.');
            } else {
                foreach ($isbns as $isbn) {
                    try {
                        $result = $importer->import($isbn);
                        $results[] = [
                            'isbn' => $isbn,
                            'status' => $result['status'],
                            'message' => $result['message'],
                        ];
                    } catch (\Throwable $exception) {
                        $results[] = [
                            'isbn' => $isbn,
                            'status' => 'error',
                            'message' => $exception->getMessage(),
                        ];
                    }
                }
            }
        }

        return $this->render('librarian/import_isbn.html.twig', [
            'results' => $results,
        ]);
    }
}