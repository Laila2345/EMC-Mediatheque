<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AdminFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public static function getGroups(): array
    {
        return ['default', 'admin'];
    }

    public function load(ObjectManager $manager): void
    {
        $user = $manager->getRepository(User::class)
            ->findOneBy(['email' => 'admin@example.com']);

        if (!$user) {
            $user = new User();
        }

        $password = $_ENV['DEMO_ADMIN_PASSWORD'] ?? $_SERVER['DEMO_ADMIN_PASSWORD'] ?? '';
        if ($password === '') {
            throw new \RuntimeException('DEMO_ADMIN_PASSWORD doit être définie dans .env.');
        }
        $user->setEmail('admin@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword(
            $this->passwordHasher->hashPassword(
                $user,
                $password
            )
        );

        $manager->persist($user);
        $manager->flush();
    }
}
