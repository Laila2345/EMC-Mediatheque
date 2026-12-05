<?php

namespace App\Tests\Integration;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\LibrarySite;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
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
     * Deux exemplaires disponibles : les deux premiers de la file sont servis,
     * pas seulement le premier.
     */
    public function testEveryAvailableCopyIsSetAsideInQueueOrder(): void
    {
        [$site, $edition, $copy, $plan] = $this->createCatalogue();
        $secondCopy = (new Copy())
            ->setInventorycode('INV-QUEUE-0002')
            ->setStatus('DISPONIBLE')
            ->setPhysicalCondition('BON')
            ->setEdition($edition)
            ->setLibrarySite($site);
        $edition->addCopy($secondCopy);
        $this->em->persist($secondCopy);

        $memberX = $this->createMember('ADH-QUEUE-X', $plan);
        $memberD = $this->createMember('ADH-QUEUE-D', $plan);
        $olderWaiting = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-20 10:00:00'))
            ->setStatus('EN_ATTENTE')
            ->setMember($memberX)
            ->setEdition($edition)
            ->setPickupSite($site);
        $edition->addReservation($olderWaiting);
        $this->em->persist($olderWaiting);
        $this->em->flush();

        $reservationD = $this->manager->reserve($memberD, $edition, $site, new \DateTimeImmutable('2026-12-05 10:00:00'));

        self::assertSame('NOTIFIEE', $olderWaiting->getStatus());
        self::assertSame('NOTIFIEE', $reservationD->getStatus());
    }

    /**
     * Tâche planifiée : une mise de côté expirée est libérée, le réservant
     * suivant est notifié et reçoit un email.
     */
    public function testExpiredHoldIsReleasedAndNextMemberIsEmailed(): void
    {
        [$site, $edition, , $plan] = $this->createCatalogue();
        $memberB = $this->createMember('ADH-QUEUE-B', $plan);
        $memberC = $this->createMember('ADH-QUEUE-C', $plan);

        $userC = (new User())
            ->setEmail('adherent.c@example.com')
            ->setRoles(['ROLE_MEMBER'])
            ->setPassword('inutilise')
            ->setMember($memberC);
        $this->em->persist($userC);

        $holdB = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-28 10:00:00'))
            ->setStatus('NOTIFIEE')
            ->setNotifiedAt(new \DateTimeImmutable('2026-11-29 10:00:00'))
            ->setExpiresAt(new \DateTimeImmutable('2026-12-01 10:00:00'))
            ->setMember($memberB)
            ->setEdition($edition)
            ->setPickupSite($site);
        $waitingC = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-30 10:00:00'))
            ->setStatus('EN_ATTENTE')
            ->setMember($memberC)
            ->setEdition($edition)
            ->setPickupSite($site);
        $edition->addReservation($holdB);
        $edition->addReservation($waitingC);
        $this->em->persist($holdB);
        $this->em->persist($waitingC);
        $this->em->flush();

        /** @var LoanManager $manager */
        $manager = self::getContainer()->get(LoanManager::class);
        $expired = $manager->expireHolds(new \DateTimeImmutable('2026-12-02 10:00:00'));

        self::assertSame(1, $expired);
        self::assertSame('EXPIREE', $holdB->getStatus());
        self::assertSame('NOTIFIEE', $waitingC->getStatus());
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'To', 'adherent.c@example.com');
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
