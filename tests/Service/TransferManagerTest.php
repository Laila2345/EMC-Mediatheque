<?php

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\InterSiteTransfer;
use App\Entity\LibrarySite;
use App\Service\LoanManager;
use App\Service\TransferManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class TransferManagerTest extends TestCase
{
    private LibrarySite $central;
    private LibrarySite $alQods;

    protected function setUp(): void
    {
        $this->central = (new LibrarySite())->setName('Centrale')->setIsActive(true);
        $this->alQods = (new LibrarySite())->setName('Al Qods')->setIsActive(true);
    }

    private function createManager(): TransferManager
    {
        $em = $this->createStub(EntityManagerInterface::class);

        return new TransferManager($em, new LoanManager($em));
    }

    private function availableCopy(): Copy
    {
        return (new Copy())
            ->setInventorycode('EX-TEST')
            ->setStatus('DISPONIBLE')
            ->setLibrarySite($this->central)
            ->setEdition(new Edition());
    }

    public function testTransferFollowsRequestShipReceive(): void
    {
        $manager = $this->createManager();
        $copy = $this->availableCopy();

        $transfer = $manager->request($copy, $this->alQods);
        self::assertSame('DEMANDE', $transfer->getStatus());
        self::assertSame($this->central, $transfer->getSourceSite());

        $manager->ship($transfer);
        self::assertSame('EN_TRANSIT', $transfer->getStatus());
        self::assertSame('EN_TRANSIT', $copy->getStatus());

        $manager->receive($transfer);
        self::assertSame('RECU', $transfer->getStatus());
        self::assertSame('DISPONIBLE', $copy->getStatus());
        self::assertSame($this->alQods, $copy->getLibrarySite());
    }

    public function testBorrowedCopyCannotBeTransferred(): void
    {
        $copy = $this->availableCopy()->setStatus('LOUE');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Seul un exemplaire disponible peut être transféré.');

        $this->createManager()->request($copy, $this->alQods);
    }

    public function testCopyCannotBeTransferredToItsOwnSite(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('L\'exemplaire est déjà dans cette médiathèque.');

        $this->createManager()->request($this->availableCopy(), $this->central);
    }

    public function testOnlyOneOpenTransferPerCopy(): void
    {
        $manager = $this->createManager();
        $copy = $this->availableCopy();
        $manager->request($copy, $this->alQods);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Un transfert est déjà en cours pour cet exemplaire.');

        $manager->request($copy, $this->alQods);
    }

    public function testShippedTransferCannotBeCancelled(): void
    {
        $transfer = (new InterSiteTransfer())->setStatus('EN_TRANSIT');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Un transfert déjà expédié ne peut plus être annulé.');

        $this->createManager()->cancel($transfer);
    }
}
