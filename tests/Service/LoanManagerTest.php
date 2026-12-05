<?php

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\LibrarySite;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Service\LoanManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

class LoanManagerTest extends TestCase
{
    private function createManager(): LoanManager
    {
        $em = $this->createStub(EntityManagerInterface::class);

        return new LoanManager($em);
    }

    private function createMemberWithSubscription(): Member
    {
        $plan = (new SubscriptionPlan())
            ->setName('Standard test')
            ->setMaxLoans(5)
            ->setLoanDurationDays(21)
            ->setMaxRenewals(1)
            ->setDailyFineAmount('1.50')
            ->setIsActive(true);

        $subscription = (new Subscription())
            ->setStartDate(new \DateTimeImmutable('2026-01-01'))
            ->setEndDate(new \DateTimeImmutable('2027-01-01'))
            ->setStatus('ACTIVE')
            ->setCreatedAt(new \DateTimeImmutable())
            ->setPlan($plan);

        $member = new Member();
        $member->setIsActive(true);
        $member->addSubscription($subscription);

        return $member;
    }

    public function testInactiveMemberCannotBorrow(): void
    {
        $member = $this->createMemberWithSubscription();
        $member->setIsActive(false);

        $copy = (new Copy())->setStatus('DISPONIBLE');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Le membre est inactif.');

        $this->createManager()->createLoan(
            $member,
            $copy,
            new \DateTimeImmutable('2026-12-02')
        );
    }

    public function testUnavailableCopyCannotBeBorrowed(): void
    {
        $member = $this->createMemberWithSubscription();
        $copy = (new Copy())->setStatus('LOUE');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Exemplaire indisponible.');

        $this->createManager()->createLoan(
            $member,
            $copy,
            new \DateTimeImmutable('2026-12-02')
        );
    }

    public function testMemberWithoutActiveSubscriptionCannotBorrow(): void
    {
        $member = new Member();
        $member->setIsActive(true);

        $copy = (new Copy())->setStatus('DISPONIBLE');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Aucun abonnement valide.');

        $this->createManager()->createLoan(
            $member,
            $copy,
            new \DateTimeImmutable('2026-12-02')
        );
    }

    public function testReservationNotificationExpiresAfter48Hours(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $manager = new LoanManager($em);
        $edition = new Edition();

        $reservation = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-12-01 10:00:00'))
            ->setStatus('EN_ATTENTE');

        $edition->addReservation($reservation);

        $result = $manager->notifyNextReservation(
            $edition,
            new \DateTimeImmutable('2026-12-02 10:00:00')
        );

        self::assertSame($reservation, $result);
        self::assertSame('NOTIFIEE', $reservation->getStatus());
        self::assertEquals(
            new \DateTimeImmutable('2026-12-04 10:00:00'),
            $reservation->getExpiresAt()
        );
    }

    public function testExpiredReservationIsSkippedForNextMember(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $manager = new LoanManager($em);
        $edition = new Edition();

        $expired = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-28'))
            ->setStatus('NOTIFIEE')
            ->setNotifiedAt(new \DateTimeImmutable('2026-11-28'))
            ->setExpiresAt(new \DateTimeImmutable('2026-11-30'));

        $next = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-11-29'))
            ->setStatus('EN_ATTENTE');

        $edition->addReservation($expired);
        $edition->addReservation($next);

        $result = $manager->notifyNextReservation(
            $edition,
            new \DateTimeImmutable('2026-12-02')
        );

        self::assertSame('EXPIREE', $expired->getStatus());
        self::assertSame($next, $result);
        self::assertSame('NOTIFIEE', $next->getStatus());
    }

    public function testLoanCanBeRenewed(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $member = $this->createMemberWithSubscription();
        $edition = new Edition();
        $copy = (new Copy())->setStatus('LOUE')->setEdition($edition);

        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setStatus('EN_COURS')
            ->setRenewalCount(0)
            ->setDueDate(new \DateTimeImmutable('2026-12-10'));

        $result = (new LoanManager($em))->renewLoan(
            $loan,
            new \DateTimeImmutable('2026-12-02')
        );

        self::assertSame($loan, $result);
        self::assertSame(1, $loan->getRenewalCount());
        self::assertEquals(
            new \DateTimeImmutable('2026-12-31'),
            $loan->getDueDate()
        );
    }

    public function testLoanCannotBeRenewedWhenReservationIsPending(): void
    {
        $member = $this->createMemberWithSubscription();
        $edition = new Edition();
        $copy = (new Copy())->setStatus('LOUE')->setEdition($edition);

        $reservation = (new Reservation())
            ->setCreatedAt(new \DateTimeImmutable('2026-12-01'))
            ->setStatus('EN_ATTENTE');

        $edition->addReservation($reservation);

        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setStatus('EN_COURS')
            ->setRenewalCount(0)
            ->setDueDate(new \DateTimeImmutable('2026-12-10'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('en attente');

        $this->createManager()->renewLoan(
            $loan,
            new \DateTimeImmutable('2026-12-02')
        );
    }

    public function testReturningLoanMakesCopyAvailable(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $member = $this->createMemberWithSubscription();
        $copy = (new Copy())->setStatus('LOUE');

        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setLoanDate(new \DateTimeImmutable('2026-11-01'))
            ->setDueDate(new \DateTimeImmutable('2026-12-10'))
            ->setStatus('EN_COURS');

        $result = (new LoanManager($em))->returnLoan(
            $loan,
            new \DateTimeImmutable('2026-12-02')
        );

        self::assertSame($loan, $result);
        self::assertSame('RETOURNE', $loan->getStatus());
        self::assertSame('DISPONIBLE', $copy->getStatus());
        self::assertNotNull($loan->getReturnDate());
        self::assertNull($loan->getFine());
    }

    public function testLateReturnCreatesCorrectFine(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')
            ->with(self::isInstanceOf(\App\Entity\Fine::class));
        $em->expects(self::once())->method('flush');

        $member = $this->createMemberWithSubscription();
        $copy = (new Copy())->setStatus('LOUE');

        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setLoanDate(new \DateTimeImmutable('2026-11-01'))
            ->setDueDate(new \DateTimeImmutable('2026-11-20'))
            ->setStatus('EN_COURS');

        (new LoanManager($em))->returnLoan(
            $loan,
            new \DateTimeImmutable('2026-12-02')
        );

        self::assertNotNull($loan->getFine());
        self::assertSame('18.00', $loan->getFine()->getAmount());
        self::assertSame('RETARD', $loan->getFine()->getReason());
        self::assertSame('IMPAYEE', $loan->getFine()->getStatus());
    }
public function testLostCopyIsMarkedUnavailable(): void
{
    $manager = $this->createManager();
    $copy = (new Copy())->setStatus('DISPONIBLE');

    $manager->markCopyUnavailable($copy, 'PERDU');

    $this->assertSame('PERDU', $copy->getStatus());
}

public function testDamagedCopyIsMarkedUnavailable(): void
{
    $manager = $this->createManager();
    $copy = (new Copy())->setStatus('DISPONIBLE');

    $manager->markCopyUnavailable($copy, 'ENDOMMAGE');

    $this->assertSame('ENDOMMAGE', $copy->getStatus());
    $this->assertSame('ENDOMMAGE', $copy->getPhysicalCondition());
}
public function testMemberCannotExceedMaximumLoans(): void
{
    $manager = $this->createManager();
    $member = $this->createMemberWithSubscription();

    for ($i = 0; $i < 5; $i++) {
        $loan = (new Loan())->setStatus('EN_COURS');
        $member->addLoan($loan);
    }

    $copy = (new Copy())->setStatus('DISPONIBLE');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('atteinte');

    $manager->createLoan(
        $member,
        $copy,
        new \DateTimeImmutable('2026-12-02')
    );
}
public function testMemberCannotBorrowWithExpiredSubscription(): void
{
    $manager = $this->createManager();
    $member = $this->createMemberWithSubscription();

    $subscription = $member->getSubscriptions()->first();
    $subscription->setEndDate(new \DateTimeImmutable('2026-12-01'));

    $copy = (new Copy())->setStatus('DISPONIBLE');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Aucun abonnement valide');

    $manager->createLoan(
        $member,
        $copy,
        new \DateTimeImmutable('2026-12-02')
    );
}
public function testLoanCannotBeRenewedWhenRenewalLimitIsReached(): void
{
    $manager = $this->createManager();
    $member = $this->createMemberWithSubscription();

    $copy = (new Copy())->setStatus('LOUE');

    $loan = (new Loan())
        ->setStatus('EN_COURS')
        ->setRenewalCount(1)
        ->setDueDate(new \DateTimeImmutable('2026-12-10'))
        ->setMember($member)
        ->setCopy($copy);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Nombre maximal de renouvellements');

    $manager->renewLoan(
        $loan,
        new \DateTimeImmutable('2026-12-02')
    );
}
public function testReservationsAreNotifiedInFifoOrder(): void
{
    $manager = $this->createManager();
    $edition = new Edition();

    $member1 = new Member();
    $member2 = new Member();

    $first = (new Reservation())
        ->setCreatedAt(new \DateTimeImmutable('2026-12-01'))
        ->setStatus('EN_ATTENTE')
        ->setMember($member1)
        ->setEdition($edition);

    $second = (new Reservation())
        ->setCreatedAt(new \DateTimeImmutable('2026-12-02'))
        ->setStatus('EN_ATTENTE')
        ->setMember($member2)
        ->setEdition($edition);

    $edition->addReservation($second);
    $edition->addReservation($first);

    $notified = $manager->notifyNextReservation(
        $edition,
        new \DateTimeImmutable('2026-12-02')
    );

    $this->assertSame($first, $notified);
    $this->assertSame('NOTIFIEE', $first->getStatus());
    $this->assertSame('EN_ATTENTE', $second->getStatus());
}
public function testLoanCannotBeRenewedWhenCopyIsUnavailable(): void
{
    $manager = $this->createManager();
    $member = $this->createMemberWithSubscription();

    $copy = (new Copy())
        ->setStatus('PERDU');

    $edition = new Edition();
    $copy->setEdition($edition);

    $loan = (new Loan())
        ->setStatus('EN_COURS')
        ->setRenewalCount(0)
        ->setDueDate(new \DateTimeImmutable('2026-12-10'))
        ->setMember($member)
        ->setCopy($copy);

    $this->expectException(\LogicException::class);

    $manager->renewLoan(
        $loan,
        new \DateTimeImmutable('2026-12-02')
    );
}

    public function testReservationEntersQueueWhenNoCopyIsAvailable(): void
    {
        $member = $this->createMemberWithSubscription();
        $edition = new Edition();

        $reservation = $this->createManager()->reserve(
            $member,
            $edition,
            new LibrarySite(),
            new \DateTimeImmutable('2026-12-02')
        );

        self::assertSame('EN_ATTENTE', $reservation->getStatus());
        self::assertSame($member, $reservation->getMember());
        self::assertTrue($member->getReservations()->contains($reservation));
    }

    public function testMemberCannotReserveTheSameEditionTwice(): void
    {
        $member = $this->createMemberWithSubscription();
        $edition = new Edition();
        $manager = $this->createManager();
        $date = new \DateTimeImmutable('2026-12-02');

        $manager->reserve($member, $edition, new LibrarySite(), $date);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Vous avez déjà une réservation en cours pour cette édition.');

        $manager->reserve($member, $edition, new LibrarySite(), $date);
    }

    public function testMemberCannotReserveAnEditionHeIsBorrowing(): void
    {
        $member = $this->createMemberWithSubscription();
        $edition = new Edition();
        $copy = (new Copy())->setStatus('LOUE')->setEdition($edition);

        $loan = (new Loan())->setCopy($copy)->setStatus('EN_COURS');
        $member->addLoan($loan);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Vous empruntez déjà un exemplaire de cette édition.');

        $this->createManager()->reserve($member, $edition, new LibrarySite(), new \DateTimeImmutable('2026-12-02'));
    }

    public function testMemberCanCancelHisReservation(): void
    {
        $member = $this->createMemberWithSubscription();
        $reservation = (new Reservation())->setStatus('EN_ATTENTE')->setMember($member);

        $this->createManager()->cancelReservation($reservation, $member);

        self::assertSame('ANNULEE', $reservation->getStatus());
    }

    public function testMemberCannotCancelAnotherMembersReservation(): void
    {
        $owner = $this->createMemberWithSubscription();
        $otherMember = $this->createMemberWithSubscription();
        $reservation = (new Reservation())->setStatus('EN_ATTENTE')->setMember($owner);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cette réservation ne vous appartient pas.');

        $this->createManager()->cancelReservation($reservation, $otherMember);
    }

    public function testReturningALostCopyKeepsItOutOfCirculation(): void
    {
        $member = $this->createMemberWithSubscription();
        $copy = (new Copy())->setStatus('PERDU');

        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setLoanDate(new \DateTimeImmutable('2026-11-01'))
            ->setDueDate(new \DateTimeImmutable('2026-12-10'))
            ->setStatus('EN_COURS');

        $this->createManager()->returnLoan($loan, new \DateTimeImmutable('2026-12-02'));

        self::assertSame('RETOURNE', $loan->getStatus());
        self::assertSame('PERDU', $copy->getStatus());
    }

    public function testUnpaidFineCanBePaid(): void
    {
        $fine = (new Fine())->setAmount('4.50')->setStatus('IMPAYEE');
        $date = new \DateTimeImmutable('2026-12-05 11:00:00');

        $this->createManager()->payFine($fine, $date);

        self::assertSame('PAYEE', $fine->getStatus());
        self::assertEquals($date, $fine->getPaidAt());
    }

    public function testPaidFineCannotBePaidTwice(): void
    {
        $fine = (new Fine())->setAmount('4.50')->setStatus('PAYEE');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cette amende est déjà réglée.');

        $this->createManager()->payFine($fine);
    }

    public function testLoansPastTheirDueDateBecomeOverdue(): void
    {
        $late = (new Loan())->setStatus('EN_COURS')->setDueDate(new \DateTimeImmutable('2026-12-01'));
        $dueToday = (new Loan())->setStatus('EN_COURS')->setDueDate(new \DateTimeImmutable('2026-12-05'));

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([$late, $dueToday]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $updated = (new LoanManager($em))->markOverdueLoans(new \DateTimeImmutable('2026-12-05 09:00:00'));

        self::assertSame(1, $updated);
        self::assertSame('EN_RETARD', $late->getStatus());
        self::assertSame('EN_COURS', $dueToday->getStatus());
    }
}
