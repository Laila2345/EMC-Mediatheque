<?php

namespace App\Tests\Integration;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\LibrarySite;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Service\LoanManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * File d'attente sur une vraie base MySQL : « le premier réservant est servi
 * au retour du document » (sujet, niveau 2).
 *
 * Scénario : A emprunte le seul exemplaire, B le réserve, A le rend.
 * B est notifié ; C ne peut pas emprunter l'exemplaire mis de côté ; B peut,
 * et sa réservation est alors honorée.
 */
class ReservationQueueTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private LoanManager $manager;

    protected function setUp(): void
    {
        // Environnement forcé : dans Docker, APP_ENV=dev l'emporte sur phpunit.dist.xml.
        self::bootKernel(['environment' => 'test']);

        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->em->getConfiguration()->setUseSchemaEditorApi(true);

        $connection = $this->em->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $connection->fetchFirstColumn(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()'
        );
        foreach ($tables as $table) {
            $connection->executeStatement('DROP TABLE `' . $table . '`');
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        $this->manager = new LoanManager($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->close();

        parent::tearDown();
    }

    public function testFirstReserverIsServedWhenTheCopyComesBack(): void
    {
        [$site, $edition, $copy, $plan] = $this->createCatalogue();
        $memberA = $this->createMember('ADH-QUEUE-A', $plan);
        $memberB = $this->createMember('ADH-QUEUE-B', $plan);
        $memberC = $this->createMember('ADH-QUEUE-C', $plan);
        $this->em->flush();

        $day1 = new \DateTimeImmutable('2026-12-01 10:00:00');
        $day2 = new \DateTimeImmutable('2026-12-02 10:00:00');
        $day3 = new \DateTimeImmutable('2026-12-03 10:00:00');

        // A emprunte le seul exemplaire.
        $loanA = $this->manager->createLoan($memberA, $copy, $day1);

        // B réserve : aucun exemplaire disponible, il entre dans la file.
        $reservationB = $this->manager->reserve($memberB, $edition, $site, $day2);
        self::assertSame('EN_ATTENTE', $reservationB->getStatus());

        // A rend l'exemplaire : B est notifié, l'exemplaire est mis de côté 48 h.
        $this->manager->returnLoan($loanA, $day3);
        self::assertSame('NOTIFIEE', $reservationB->getStatus());
        self::assertEquals($day3->modify('+48 hours'), $reservationB->getExpiresAt());
        self::assertSame('DISPONIBLE', $copy->getStatus());

        // C ne peut pas emprunter l'exemplaire mis de côté pour B.
        try {
            $this->manager->createLoan($memberC, $copy, $day3);
            self::fail('L\'exemplaire mis de côté pour B n\'aurait pas dû être prêté à C.');
        } catch (\LogicException $e) {
            self::assertSame('Exemplaire mis de côté pour l\'adhérent qui l\'a réservé.', $e->getMessage());
        }

        // B l'emprunte : sa réservation est honorée.
        $loanB = $this->manager->createLoan($memberB, $copy, $day3);
        self::assertSame('EN_COURS', $loanB->getStatus());

        $this->em->clear();
        $reservationInDatabase = $this->em->find(Reservation::class, $reservationB->getId());
        self::assertSame('HONOREE', $reservationInDatabase->getStatus());
    }

    public function testExpiredHoldNoLongerBlocksOtherMembers(): void
    {
        [$site, $edition, $copy, $plan] = $this->createCatalogue();
        $memberB = $this->createMember('ADH-QUEUE-B', $plan);
        $memberC = $this->createMember('ADH-QUEUE-C', $plan);

        // B a été notifié il y a 3 jours : sa mise de côté de 48 h est expirée.
        $reservation = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-28 10:00:00'))
            ->setStatus('NOTIFIEE')
            ->setNotifiedAt(new \DateTimeImmutable('2026-11-29 10:00:00'))
            ->setExpiresAt(new \DateTimeImmutable('2026-12-01 10:00:00'))
            ->setMember($memberB)
            ->setEdition($edition)
            ->setPickupSite($site);
        $this->em->persist($reservation);
        $this->em->flush();

        $loan = $this->manager->createLoan($memberC, $copy, new \DateTimeImmutable('2026-12-02 10:00:00'));

        self::assertSame('EN_COURS', $loan->getStatus());
    }

    /**
     * @return array{0: LibrarySite, 1: Edition, 2: Copy, 3: SubscriptionPlan}
     */
    private function createCatalogue(): array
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
            ->setInventorycode('INV-QUEUE-0001')
            ->setStatus('DISPONIBLE')
            ->setPhysicalCondition('BON')
            ->setEdition($edition)
            ->setLibrarySite($site);
        $edition->addCopy($copy);

        $plan = (new SubscriptionPlan())
            ->setName('Standard')
            ->setMaxLoans(5)
            ->setLoanDurationDays(21)
            ->setMaxRenewals(1)
            ->setDailyFineAmount('1.50')
            ->setIsActive(true);

        foreach ([$site, $work, $edition, $copy, $plan] as $entity) {
            $this->em->persist($entity);
        }

        return [$site, $edition, $copy, $plan];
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

        $this->em->persist($member);
        $this->em->persist($subscription);

        return $member;
    }
}
