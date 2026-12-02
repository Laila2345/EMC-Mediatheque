<?php

namespace App\Service;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\WorkContributor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class OpenLibraryImporter
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private EntityManagerInterface $em
    ) {
    }

    public function import(string $isbn): array
    {
        $isbn = strtoupper(preg_replace('/[\s-]+/', '', trim($isbn)));

        if (!preg_match('/^(?:[0-9]{13}|[0-9]{9}[0-9X])$/', $isbn)) {
            throw new \InvalidArgumentException('Format ISBN invalide.');
        }

        $existing = $this->em->getRepository(Edition::class)->findOneBy(['isbn' => $isbn]);

        if ($existing !== null) {
            return [
                'status' => 'duplicate',
                'message' => 'ISBN déjà présent : ' . $existing->getWork()->getTitle(),
            ];
        }

        $url = 'https://openlibrary.org/api/books?bibkeys='
            . rawurlencode('ISBN:' . $isbn)
            . '&format=json&jscmd=data';

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 15,
                'headers' => ['User-Agent' => 'EMC-Mediatheque/1.0'],
            ]);

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('Open Library est momentanément inaccessible.');
        }

        if ($statusCode !== 200) {
            throw new \RuntimeException('Erreur de communication avec Open Library.');
        }

        $book = $data['ISBN:' . $isbn] ?? null;

        if (!is_array($book) || empty($book['title'])) {
            throw new \RuntimeException('Aucun ouvrage trouvé pour cet ISBN.');
        }

        $title = mb_substr(trim((string) $book['title']), 0, 255);
        $work = $this->em->getRepository(Work::class)->findOneBy(['title' => $title]);

        if ($work === null) {
            $work = (new Work())
                ->setTitle($title)
                ->setDescription(null)
                ->setDocumentType('ROMAN');

            $this->em->persist($work);
        }

        $publishers = $book['publishers'] ?? [];
        $publisher = isset($publishers[0]['name'])
            ? mb_substr((string) $publishers[0]['name'], 0, 150)
            : null;

        $year = null;
        if (!empty($book['publish_date'])) {
            if (preg_match('/\b(1[0-9]{3}|20[0-9]{2})\b/', $book['publish_date'], $matches)) {
                $year = (int) $matches[1];
            }
        }

        $coverUrl = $book['cover']['large']
            ?? $book['cover']['medium']
            ?? $book['cover']['small']
            ?? null;

        if ($coverUrl !== null && !filter_var($coverUrl, FILTER_VALIDATE_URL)) {
            $coverUrl = null;
        }

        $edition = (new Edition())
            ->setIsbn($isbn)
            ->setPublisher($publisher)
            ->setPublicationYear($year)
            ->setLanguage('fr')
            ->setFormat('PAPIER')
            ->setCoverUrl($coverUrl)
            ->setWork($work);

        $work->addEdition($edition);
        $this->em->persist($edition);

        $authors = $book['authors'] ?? [];
        $authorNames = [];

        foreach ($authors as $authorData) {
            $name = trim((string) ($authorData['name'] ?? ''));

            if ($name === '' || in_array(mb_strtolower($name), $authorNames, true)) {
                continue;
            }

            $authorNames[] = mb_strtolower($name);
            $parts = preg_split('/\s+/', $name);
            $lastName = array_pop($parts);
            $firstName = trim(implode(' ', $parts));

            if ($firstName === '') {
                $firstName = $lastName;
                $lastName = 'Inconnu';
            }

            $firstName = mb_substr($firstName, 0, 100);
            $lastName = mb_substr($lastName, 0, 100);

            $contributor = $this->em->getRepository(Contributor::class)->findOneBy([
                'firstName' => $firstName,
                'lastName' => $lastName,
            ]);

            if ($contributor === null) {
                $contributor = (new Contributor())
                    ->setFirstName($firstName)
                    ->setLastName($lastName);

                $this->em->persist($contributor);
            }

            $alreadyLinked = false;
            foreach ($work->getWorkContributors() as $link) {
                if ($link->getContributor() === $contributor && $link->getRole() === 'AUTEUR') {
                    $alreadyLinked = true;
                    break;
                }
            }

            if (!$alreadyLinked) {
                $link = (new WorkContributor())
                    ->setRole('AUTEUR')
                    ->setWork($work)
                    ->setContributor($contributor);

                $work->addWorkContributor($link);
                $this->em->persist($link);
            }
        }

        $this->em->flush();

        return [
            'status' => 'success',
            'message' => $title . ' — ISBN ' . $isbn,
        ];
    }
}