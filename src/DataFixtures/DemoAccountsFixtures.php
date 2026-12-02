<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class DemoAccountsFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public static function getGroups(): array
    {
        return ['demo_accounts'];
    }

    public function load(ObjectManager $manager): void
    {
        $accounts = [
            'bibliothecaire@example.com' => [
                'ROLE_LIBRARIAN',
                $_ENV['DEMO_LIBRARIAN_PASSWORD'] ?? $_SERVER['DEMO_LIBRARIAN_PASSWORD'] ?? '',
            ],
            'membre001@example.com' => [
                'ROLE_MEMBER',
                $_ENV['DEMO_MEMBER_PASSWORD'] ?? $_SERVER['DEMO_MEMBER_PASSWORD'] ?? '',
            ],
        ];

        foreach ($accounts as $email => [$role, $password]) {
            if ($password === '') {
                throw new \RuntimeException('Missing demo password for ' . $email);
            }

            $user = $manager->getRepository(User::class)->findOneBy(['email' => $email]);

            if (!$user) {
                throw new \RuntimeException('Account not found: ' . $email . '. Load AppFixtures first.');
            }

            $user->setRoles([$role]);
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
            $manager->persist($user);
        }

        $manager->flush();
    }
}
