<?php

namespace App\Entity;

use App\Repository\WorkContributorRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WorkContributorRepository::class)]
class WorkContributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    private ?string $role = null;

    #[ORM\ManyToOne(inversedBy: 'workContributors')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Work $work = null;

    #[ORM\ManyToOne(inversedBy: 'workContributions')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Contributor $contributor = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function setWork(?Work $work): static
    {
        $this->work = $work;

        return $this;
    }

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function setContributor(?Contributor $contributor): static
    {
        $this->contributor = $contributor;

        return $this;
    }
}
