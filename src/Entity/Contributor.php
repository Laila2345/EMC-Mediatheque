<?php

namespace App\Entity;

use App\Repository\ContributorRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ContributorRepository::class)]
class Contributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    private ?string $lastName = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $biography = null;

    /**
     * @var Collection<int, WorkContributor>
     */
    #[ORM\OneToMany(targetEntity: WorkContributor::class, mappedBy: 'contributor')]
    private Collection $workContributions;

    /**
     * @var Collection<int, EditionContributor>
     */
    #[ORM\OneToMany(targetEntity: EditionContributor::class, mappedBy: 'contributor')]
    private Collection $editionContributions;

    public function __construct()
    {
        $this->workContributions = new ArrayCollection();
        $this->editionContributions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getBiography(): ?string
    {
        return $this->biography;
    }

    public function setBiography(?string $biography): static
    {
        $this->biography = $biography;

        return $this;
    }

    /**
     * @return Collection<int, WorkContributor>
     */
    public function getWorkContributions(): Collection
    {
        return $this->workContributions;
    }

    public function addWorkContribution(WorkContributor $workContribution): static
    {
        if (!$this->workContributions->contains($workContribution)) {
            $this->workContributions->add($workContribution);
            $workContribution->setContributor($this);
        }

        return $this;
    }

    public function removeWorkContribution(WorkContributor $workContribution): static
    {
        if ($this->workContributions->removeElement($workContribution)) {
            // set the owning side to null (unless already changed)
            if ($workContribution->getContributor() === $this) {
                $workContribution->setContributor(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, EditionContributor>
     */
    public function getEditionContributions(): Collection
    {
        return $this->editionContributions;
    }

    public function addEditionContribution(EditionContributor $editionContribution): static
    {
        if (!$this->editionContributions->contains($editionContribution)) {
            $this->editionContributions->add($editionContribution);
            $editionContribution->setContributor($this);
        }

        return $this;
    }

    public function removeEditionContribution(EditionContributor $editionContribution): static
    {
        if ($this->editionContributions->removeElement($editionContribution)) {
            // set the owning side to null (unless already changed)
            if ($editionContribution->getContributor() === $this) {
                $editionContribution->setContributor(null);
            }
        }

        return $this;
    }
}
