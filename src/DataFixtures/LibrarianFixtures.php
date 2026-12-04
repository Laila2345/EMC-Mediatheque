<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class LibrarianFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public static function getGroups(): array
    {
        return ['default', 'librarian'];
    }

    public function load(ObjectManager $manager): void
    {
        $existing = $manager->getRepository(User::class)
            ->findOneBy(['email' => 'bibliothecaire@example.com']);

        if ($existing !== null) {
            return;
        }

        $password = $_ENV['DEMO_LIBRARIAN_PASSWORD'] ?? $_SERVER['DEMO_LIBRARIAN_PASSWORD'] ?? '';
        if ($password === '') {
            throw new \RuntimeException('DEMO_LIBRARIAN_PASSWORD must be defined in .env.');
        }
        $user = $existing ?? new User();
        $user->setEmail('bibliothecaire@example.com');
        $user->setRoles(['ROLE_LIBRARIAN']);
        $user->setPassword(
            $this->passwordHasher->hashPassword($user, $password)
        );

        $manager->persist($user);
        $manager->flush();
    }
}
