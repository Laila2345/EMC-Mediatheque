<?php

namespace App\Tests\Functional;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\InterSiteTransfer;
use App\Entity\LibrarySite;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours complets dans le navigateur de test : les pages s'affichent, les
 * formulaires (avec leur jeton CSRF) passent par les services métier, et les
 * droits d'accès sont respectés.
 */
class CirculationPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private LibrarySite $central;
    private LibrarySite $alQods;
    private Work $work;
    private Edition $edition;
    private Copy $copy;
    private User $librarian;
    private User $memberUser;
    private User $admin;

    protected function setUp(): void
    {
        // Environnement forcé : dans Docker, APP_ENV=dev l'emporte sur phpunit.dist.xml.
        $this->client = static::createClient(['environment' => 'test']);
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->getConfiguration()->setUseSchemaEditorApi(true);

        $connection = $this->em->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($connection->fetchFirstColumn(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()'
        ) as $table) {
            $connection->executeStatement('DROP TABLE `' . $table . '`');
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        $this->createData();
    }

    public function testCatalogueAndLoginArePublicAndInFrench(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Le Petit Prince');

        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Connexion');
    }

    public function testDeskIsReservedToLibrarians(): void
    {
        $this->client->request('GET', '/bibliothecaire');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->memberUser);
        $this->client->request('GET', '/bibliothecaire');
        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberReservesFromTheBookPageAndCancels(): void
    {
        $this->client->loginUser($this->memberUser);
        $crawler = $this->client->request('GET', '/ouvrage/' . $this->work->getId());
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Réserver cette édition')->form([
            'pickup_site' => (string) $this->alQods->getId(),
        ]));
        self::assertResponseRedirects('/mon-espace');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Réservation enregistrée');
        self::assertSelectorTextContains('body', 'À retirer');

        $this->client->submit($crawler->selectButton('Annuler')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Réservation annulée.');
    }

    public function testLibrarianRecordsALoanAtTheDesk(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/bibliothecaire/emprunt/nouveau');

        $this->client->submit($crawler->selectButton('Enregistrer l\'emprunt')->form([
            'member_number' => 'ADH-WEB-1',
            'inventory_code' => 'EX-WEB-1',
        ]));
        self::assertResponseRedirects('/bibliothecaire');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Emprunt enregistré');

        $this->em->clear();
        self::assertSame('LOUE', $this->em->find(Copy::class, $this->copy->getId())->getStatus());
    }

    public function testLibrarianCollectsAFine(): void
    {
        $loan = (new Loan())
            ->setLoanDate(new \DateTimeImmutable('-40 days'))
            ->setDueDate(new \DateTimeImmutable('-19 days'))
            ->setReturnDate(new \DateTimeImmutable('-16 days'))
            ->setStatus('RETOURNE')
            ->setRenewalCount(0)
            ->setMember($this->memberUser->getMember())
            ->setCopy($this->copy);
        $fine = (new Fine())
            ->setAmount('4.50')
            ->setReason('RETARD')
            ->setStatus('IMPAYEE')
            ->setIssuedAt(new \DateTimeImmutable('-16 days'))
            ->setLoan($loan);
        $loan->setFine($fine);
        $this->em->persist($loan);
        $this->em->persist($fine);
        $this->em->flush();

        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/bibliothecaire/amendes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '4,50 DH');

        $this->client->submit($crawler->selectButton('Encaisser')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Amende de 4,50 DH encaissée.');

        $this->em->clear();
        self::assertSame('PAYEE', $this->em->find(Fine::class, $fine->getId())->getStatus());
    }

    public function testLibrarianTransfersACopyBetweenSites(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/bibliothecaire/transferts');

        $this->client->submit($crawler->selectButton('Demander le transfert')->form([
            'inventory_code' => 'EX-WEB-1',
            'destination' => (string) $this->alQods->getId(),
        ]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Transfert de EX-WEB-1 vers Médiathèque Al Qods demandé.');

        $this->client->submit($crawler->selectButton('Expédier')->form());
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Réceptionner')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'remis en circulation');

        $this->em->clear();
        $copy = $this->em->find(Copy::class, $this->copy->getId());
        self::assertSame('DISPONIBLE', $copy->getStatus());
        self::assertSame($this->alQods->getId(), $copy->getLibrarySite()->getId());
        self::assertSame(1, $this->em->getRepository(InterSiteTransfer::class)->count(['status' => 'RECU']));
    }

    public function testLoansCannotBeCreatedFromTheAdmin(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/loan/new');
        self::assertResponseStatusCodeSame(403);
    }

    private function createData(): void
    {
        $this->central = (new LibrarySite())->setCode('WEB-C')->setName('Médiathèque Centrale')
            ->setAddress('1 avenue Test')->setCity('Agadir')->setIsActive(true);
        $this->alQods = (new LibrarySite())->setCode('WEB-Q')->setName('Médiathèque Al Qods')
            ->setAddress('2 rue Test')->setCity('Agadir')->setIsActive(true);

        $this->work = (new Work())->setTitle('Le Petit Prince')->setDocumentType('ROMAN');
        $this->edition = (new Edition())->setLanguage('fr')->setFormat('POCHE')->setWork($this->work);
        $this->work->addEdition($this->edition);
        $this->copy = (new Copy())->setInventorycode('EX-WEB-1')->setStatus('DISPONIBLE')
            ->setPhysicalCondition('BON')->setEdition($this->edition)->setLibrarySite($this->central);
        $this->edition->addCopy($this->copy);

        $plan = (new SubscriptionPlan())->setName('Standard')->setMaxLoans(5)->setLoanDurationDays(21)
            ->setMaxRenewals(1)->setDailyFineAmount('1.50')->setIsActive(true);

        $member = (new Member())->setMemberNumber('ADH-WEB-1')->setFirstName('Amina')->setLastName('Test')
            ->setRegistrationDate(new \DateTimeImmutable('2026-01-01'))->setIsActive(true);
        $subscription = (new Subscription())->setStartDate(new \DateTimeImmutable('-1 month'))
            ->setEndDate(new \DateTimeImmutable('+11 months'))->setStatus('ACTIVE')
            ->setCreatedAt(new \DateTimeImmutable())->setPlan($plan);
        $member->addSubscription($subscription);

        $this->memberUser = (new User())->setEmail('amina@example.com')->setRoles(['ROLE_MEMBER'])
            ->setPassword('inutilise')->setMember($member);
        $this->librarian = (new User())->setEmail('biblio@example.com')->setRoles(['ROLE_LIBRARIAN'])
            ->setPassword('inutilise');
        $this->admin = (new User())->setEmail('admin@example.com')->setRoles(['ROLE_ADMIN'])
            ->setPassword('inutilise');

        foreach ([$this->central, $this->alQods, $this->work, $this->edition, $this->copy, $plan, $member,
            $subscription, $this->memberUser, $this->librarian, $this->admin] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
    }
}
