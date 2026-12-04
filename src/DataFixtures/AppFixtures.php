<?php

namespace App\DataFixtures;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContributor;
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
use App\Entity\WorkContributor;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Faker\Factory;

class AppFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    /**
     * Groupe « default » : chargé par la commande unique d'INSTALL.md.
     * Sans getGroups(), --group=default ne trouvait aucune fixture.
     */
    public static function getGroups(): array
    {
        return ['default'];
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');

        // 1. Les deux mÃƒÂ©diathÃƒÂ¨ques
        $site1 = (new LibrarySite())
            ->setCode('MED-AGA-01')
            ->setName('Médiathèque Centrale')
            ->setAddress('Avenue Hassan II')
            ->setCity('Agadir')
            ->setIsActive(true);

        $site2 = (new LibrarySite())
            ->setCode('MED-AGA-02')
            ->setName('Médiathèque Al Qods')
            ->setAddress('Quartier Al Qods')
            ->setCity('Agadir')
            ->setIsActive(true);

        $manager->persist($site1);
        $manager->persist($site2);
        $sites = [$site1, $site2];

        // 2. Formules d'abonnement
        $plans = [];

        $planData = [
            ['Découverte', 2, 14, 0, '1.00'],
            ['Standard', 5, 21, 1, '1.50'],
            ['Premium', 10, 30, 2, '2.00'],
        ];

        foreach ($planData as [$name, $max, $duration, $renewals, $fine]) {
            $plan = (new SubscriptionPlan())
                ->setName($name)
                ->setDescription('Formule ' . strtolower($name))
                ->setMaxLoans($max)
                ->setLoanDurationDays($duration)
                ->setMaxRenewals($renewals)
                ->setDailyFineAmount($fine)
                ->setIsActive(true);

            $manager->persist($plan);
            $plans[] = $plan;
        }

        // 3. Contributeurs
        $contributors = [];

        for ($i = 0; $i < 40; $i++) {
            $contributor = (new Contributor())
                ->setFirstName($faker->firstName())
                ->setLastName($faker->lastName())
                ->setBiography($faker->optional()->paragraph());

            $manager->persist($contributor);
            $contributors[] = $contributor;
        }

        // 4. Ã…â€™uvres, ÃƒÂ©ditions et exemplaires
        $copies = [];
        $editions = [];
        $copyNumber = 1;

        for ($i = 1; $i <= 100; $i++) {
            $work = (new Work())
                ->setTitle($faker->sentence(3))
                ->setSubtitle($faker->optional()->sentence())
                ->setDescription($faker->paragraph())
                ->setOriginalPublicationYear(random_int(1950, 2025))
                ->setDocumentType($faker->randomElement([
                    'ROMAN', 'ESSAI', 'BD', 'SCIENCE', 'JEUNESSE'
                ]));

            $manager->persist($work);

            // Un ou deux contributeurs par Ã…â€œuvre
            $author = $faker->randomElement($contributors);

            $workContribution = (new WorkContributor())
                ->setRole('AUTEUR')
                ->setWork($work)
                ->setContributor($author);

            $work->addWorkContributor($workContribution);
            $author->addWorkContribution($workContribution);
            $manager->persist($workContribution);

            // Une ou deux ÃƒÂ©ditions par Ã…â€œuvre
            $editionCount = random_int(1, 2);

            for ($j = 0; $j < $editionCount; $j++) {
                $edition = (new Edition())
                    ->setIsbn(sprintf('978%010d', random_int(0, 9999999999)))
                    ->setPublisher($faker->company())
                    ->setPublicationYear(random_int(2000, 2026))
                    ->setLanguage('fr')
                    ->setFormat($faker->randomElement(['PAPIER', 'POCHE', 'GRAND_FORMAT']))
                    ->setCoverUrl(null)
                    ->setWork($work);

                $work->addEdition($edition);
                $manager->persist($edition);
                $editions[] = $edition;

                $editionContributor = (new EditionContributor())
                    ->setRole('TRADUCTEUR')
                    ->setEdition($edition)
                    ->setContributor($faker->randomElement($contributors));

                $edition->addEditionContributor($editionContributor);
                $manager->persist($editionContributor);

                // Un ÃƒÂ  deux exemplaires par ÃƒÂ©dition
                $numberOfCopies = random_int(1, 2);

                for ($k = 0; $k < $numberOfCopies; $k++) {
                    $site = $faker->randomElement($sites);

                    $copy = (new Copy())
                        ->setInventorycode(sprintf('EX-%05d', $copyNumber++))
                        ->setStatus('DISPONIBLE')
                        ->setAcquisitionDate(
                            \DateTimeImmutable::createFromMutable(
                                $faker->dateTimeBetween('-3 years', 'now')
                            )
                        )
                        ->setPhysicalCondition(
                            $faker->randomElement(['BON', 'TRES_BON', 'MOYEN'])
                        )
                        ->setEdition($edition)
                        ->setLibrarySite($site);

                    $edition->addCopy($copy);
                    $site->addCopy($copy);

                    $manager->persist($copy);
                    $copies[] = $copy;
                }
            }
        }

        // 5. AdhÃƒÂ©rents, comptes utilisateurs et abonnements
        $memberPassword = $_ENV['DEMO_MEMBER_PASSWORD'] ?? $_SERVER['DEMO_MEMBER_PASSWORD'] ?? '';
        if ($memberPassword === '') {
            throw new \RuntimeException('DEMO_MEMBER_PASSWORD doit être définie dans .env.');
        }
        $members = [];

        for ($i = 1; $i <= 100; $i++) {
            $user = new User();
            $user->setEmail(sprintf('membre%03d@example.com', $i));
            $user->setRoles(['ROLE_MEMBER']);
            $user->setPassword(
                $this->passwordHasher->hashPassword($user, $memberPassword)
            );

            $member = (new Member())
                ->setMemberNumber(sprintf('ADH-%05d', $i))
                ->setFirstName($faker->firstName())
                ->setLastName($faker->lastName())
                ->setPhone($faker->phoneNumber())
                ->setAddress($faker->address())
                ->setRegistrationDate(
                    \DateTimeImmutable::createFromMutable(
                        $faker->dateTimeBetween('-2 years', '-1 day')
                    )
                )
                ->setIsActive(true)
                ->setUser($user);

            $user->setMember($member);

            $manager->persist($user);
            $manager->persist($member);

            $plan = $faker->randomElement($plans);

            $subscription = (new Subscription())
                ->setStartDate(new \DateTimeImmutable('-1 month'))
                ->setEndDate(new \DateTimeImmutable('+11 months'))
                ->setStatus('ACTIVE')
                ->setCreatedAt(new \DateTimeImmutable())
                ->setMember($member)
                ->setPlan($plan);

            $member->addSubscription($subscription);
            $plan->addSubscription($subscription);
            $manager->persist($subscription);

            $members[] = $member;
        }

        // 6. PrÃƒÂªts
        shuffle($copies);
        $loanCopies = array_slice($copies, 0, 80);

        foreach ($loanCopies as $index => $copy) {
            $member = $faker->randomElement($members);
            $loan = new Loan();

            if ($index < 40) {
                // PrÃƒÂªts retournÃƒÂ©s
                $loan->setLoanDate(new \DateTimeImmutable('-45 days'));
                $loan->setDueDate(new \DateTimeImmutable('-15 days'));
                $loan->setReturnDate(new \DateTimeImmutable('-5 days'));
                $loan->setStatus('RETOURNE');
                $copy->setStatus('DISPONIBLE');
            } elseif ($index < 65) {
                // PrÃƒÂªts en cours
                $loan->setLoanDate(new \DateTimeImmutable('-5 days'));
                $loan->setDueDate(new \DateTimeImmutable('+16 days'));
                $loan->setReturnDate(null);
                $loan->setStatus('EN_COURS');
                $copy->setStatus('LOUE');
            } else {
                // PrÃƒÂªts en retard
                $loan->setLoanDate(new \DateTimeImmutable('-25 days'));
                $loan->setDueDate(new \DateTimeImmutable('-4 days'));
                $loan->setReturnDate(null);
                $loan->setStatus('EN_RETARD');
                $copy->setStatus('LOUE');
            }

            $loan->setRenewalCount(0);
            $loan->setMember($member);
            $loan->setCopy($copy);

            $member->addLoan($loan);
            $copy->addLoan($loan);
            $manager->persist($loan);

            // PÃƒÂ©nalitÃƒÂ©s sur certains prÃƒÂªts retournÃƒÂ©s en retard
            if ($index < 15) {
                $fine = (new Fine())
                    ->setAmount('10.00')
                    ->setReason('Retard de restitution')
                    ->setStatus('IMPAYEE')
                    ->setIssuedAt(new \DateTimeImmutable('-5 days'))
                    ->setPaidAt(null)
                    ->setLoan($loan);

                $loan->setFine($fine);
                $manager->persist($fine);
            }
        }

        // 7. RÃƒÂ©servations
        for ($i = 0; $i < 20; $i++) {
            $edition = $faker->randomElement($editions);

            $reservation = (new Reservation())
                ->setCreatedAt(new \DateTimeImmutable('-' . random_int(1, 10) . ' days'))
                ->setStatus('EN_ATTENTE')
                ->setNotifiedAt(null)
                ->setExpiresAt(null)
                ->setMember($faker->randomElement($members))
                ->setEdition($edition)
                ->setPickupSite($faker->randomElement($sites));

            $manager->persist($reservation);
        }

        // 8. Transferts entre médiathèques
        $availableCopies = array_values(array_filter(
            $copies,
            static fn (Copy $copy): bool => $copy->getStatus() === 'DISPONIBLE'
        ));
        shuffle($availableCopies);

        foreach (array_slice($availableCopies, 0, min(6, count($availableCopies))) as $copy) {
            $source = $copy->getLibrarySite();
            $destination = $source === $site1 ? $site2 : $site1;

            $transfer = (new InterSiteTransfer())
                ->setRequestedAt(new \DateTimeImmutable('-10 days'))
                ->setShippedAt(new \DateTimeImmutable('-8 days'))
                ->setReceivedAt(new \DateTimeImmutable('-7 days'))
                ->setStatus('RECU')
                ->setCopy($copy)
                ->setSourceSite($source)
                ->setDestinationSite($destination);

            $copy->setLibrarySite($destination);
            $copy->addInterSiteTransfer($transfer);
            $source->addOutgoingTransfer($transfer);
            $destination->addIncomingTransfer($transfer);

            $manager->persist($transfer);
        }
        $manager->flush();
    }
}
