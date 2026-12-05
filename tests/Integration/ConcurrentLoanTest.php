<?php

namespace App\Tests\Integration;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\LibrarySite;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Service\LoanManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Prêts simultanés du même exemplaire, sur une vraie base MySQL (base de test).
 *
 * Deux EntityManager indépendants jouent le rôle de deux requêtes HTTP
 * parallèles, chacune avec sa propre connexion à la base. On reproduit
 * l'entrelacement dangereux : les deux requêtes lisent l'exemplaire alors
 * qu'il est encore DISPONIBLE, puis la première enregistre son prêt.
 * La seconde doit être refusée, et un seul prêt doit exister en base.
 */
class ConcurrentLoanTest extends KernelTestCase
{
    private EntityManagerInterface $emA;
    private EntityManagerInterface $emB;

    private int $copyId;
    private int $memberAId;
    private int $memberBId;

    protected function setUp(): void
    {
        // Environnement forcé : dans Docker, la variable APP_ENV=dev du conteneur
        // l'emporte sur la valeur définie dans phpunit.dist.xml.
        self::bootKernel(['environment' => 'test']);

        $this->emA = self::getContainer()->get('doctrine')->getManager();

        // API d'édition de schéma activée : l'ancienne API est dépréciée dans
        // Doctrine ORM 3 et PHPUnit est configuré pour échouer sur une dépréciation.
        $this->emA->getConfiguration()->setUseSchemaEditorApi(true);

        // Schéma recréé à chaque test : la base de test part toujours de zéro.
        // On vide d'abord la base de test en SQL : dropSchema() ignore ses erreurs et
        // laissait les tables en place à cause des clés étrangères.
        $connection = $this->emA->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $connection->fetchFirstColumn(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()'
        );
        foreach ($tables as $table) {
            $connection->executeStatement('DROP TABLE `' . $table . '`');
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        $metadata = $this->emA->getMetadataFactory()->getAllMetadata();
        (new SchemaTool($this->emA))->createSchema($metadata);

        $this->createDemoData();

        // Second EntityManager avec sa PROPRE connexion : c'est la « deuxième requête ».
        $config = $this->emA->getConfiguration();
        $connectionB = DriverManager::getConnection($this->emA->getConnection()->getParams(), $config);
        $this->emB = new EntityManager($connectionB, $config, $this->emA->getEventManager());
    }

    protected function tearDown(): void
    {
        $this->emB->getConnection()->close();
        $this->emA->close();

        parent::tearDown();
    }

    public function testSimultaneousLoansOfTheSameCopyAcceptOnlyOne(): void
    {
        $managerA = new LoanManager($this->emA);
        $managerB = new LoanManager($this->emB);

        $date = new \DateTimeImmutable('2026-12-02 10:00:00');

        // Les deux requêtes chargent l'exemplaire : chacune le voit DISPONIBLE.
        $copySeenByA = $this->emA->find(Copy::class, $this->copyId);
        $copySeenByB = $this->emB->find(Copy::class, $this->copyId);
        self::assertSame('DISPONIBLE', $copySeenByA->getStatus());
        self::assertSame('DISPONIBLE', $copySeenByB->getStatus());

        $memberA = $this->emA->find(Member::class, $this->memberAId);
        $memberB = $this->emB->find(Member::class, $this->memberBId);

        // La première requête enregistre son prêt.
        $loan = $managerA->createLoan($memberA, $copySeenByA, $date);
        self::assertSame('EN_COURS', $loan->getStatus());

        // La seconde, partie d'un état périmé (DISPONIBLE), doit être refusée.
        try {
            $managerB->createLoan($memberB, $copySeenByB, $date);
            self::fail('Le second prêt simultané du même exemplaire aurait dû être refusé.');
        } catch (\LogicException $e) {
            self::assertSame('Exemplaire indisponible.', $e->getMessage());
        }

        // En base : un seul prêt actif pour cet exemplaire, et l'exemplaire est LOUE.
        $activeLoans = (int) $this->emA->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM loan WHERE copy_id = ? AND status IN ('EN_COURS', 'EN_RETARD')",
            [$this->copyId]
        );
        self::assertSame(1, $activeLoans);

        $status = $this->emA->getConnection()->fetchOne(
            'SELECT status FROM copy WHERE id = ?',
            [$this->copyId]
        );
        self::assertSame('LOUE', $status);
    }

    private function createDemoData(): void
    {
        $site = (new LibrarySite())
            ->setCode('TEST-01')
            ->setName('Médiathèque de test')
            ->setAddress('1 rue du Test')
            ->setCity('Agadir')
            ->setIsActive(true);

        $work = (new Work())
            ->setTitle('Le Petit Prince')
            ->setDocumentType('LIVRE');

        $edition = (new Edition())
            ->setLanguage('fr')
            ->setFormat('BROCHE')
            ->setWork($work);

        $copy = (new Copy())
            ->setInventorycode('INV-TEST-0001')
            ->setStatus('DISPONIBLE')
            ->setPhysicalCondition('BON')
            ->setEdition($edition)
            ->setLibrarySite($site);

        $plan = (new SubscriptionPlan())
            ->setName('Standard')
            ->setMaxLoans(5)
            ->setLoanDurationDays(21)
            ->setMaxRenewals(1)
            ->setDailyFineAmount('1.50')
            ->setIsActive(true);

        $memberA = $this->createMember('ADH-TEST-A', $plan);
        $memberB = $this->createMember('ADH-TEST-B', $plan);

        foreach ([$site, $work, $edition, $copy, $plan, $memberA, $memberB] as $entity) {
            $this->emA->persist($entity);
        }
        $this->emA->flush();

        $this->copyId = $copy->getId();
        $this->memberAId = $memberA->getId();
        $this->memberBId = $memberB->getId();

        // On vide le cache de l'EntityManager : le test relit tout depuis la base.
        $this->emA->clear();
    }

    private function createMember(string $number, SubscriptionPlan $plan): Member
    {
        $subscription = (new Subscription())
            ->setStartDate(new \DateTimeImmutable('2026-01-01'))
            ->setEndDate(new \DateTimeImmutable('2027-01-01'))
            ->setStatus('ACTIVE')
            ->setCreatedAt(new \DateTimeImmutable('2026-01-01'))
            ->setPlan($plan);

        $member = (new Member())
            ->setMemberNumber($number)
            ->setFirstName('Test')
            ->setLastName($number)
            ->setRegistrationDate(new \DateTimeImmutable('2026-01-01'))
            ->setIsActive(true);
        $member->addSubscription($subscription);

        $this->emA->persist($subscription);

        return $member;
    }
}
