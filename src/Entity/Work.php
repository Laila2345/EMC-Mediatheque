<?php

namespace App\Entity;

use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WorkRepository::class)]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subtitle = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?int $originalPublicationYear = null;

    #[ORM\Column(length: 50)]
    private ?string $documentType = null;

    /**
     * @var Collection<int, Edition>
     */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work')]
    private Collection $editions;

    /**
     * @var Collection<int, WorkContributor>
     */
    #[ORM\OneToMany(targetEntity: WorkContributor::class, mappedBy: 'work')]
    private Collection $workContributors;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->workContributors = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function setSubtitle(?string $subtitle): static
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getOriginalPublicationYear(): ?int
    {
        return $this->originalPublicationYear;
    }

    public function setOriginalPublicationYear(?int $originalPublicationYear): static
    {
        $this->originalPublicationYear = $originalPublicationYear;

        return $this;
    }

    public function getDocumentType(): ?string
    {
        return $this->documentType;
    }

    public function setDocumentType(string $documentType): static
    {
        $this->documentType = $documentType;

        return $this;
    }

    /**
     * @return Collection<int, Edition>
     */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    public function addEdition(Edition $edition): static
    {
        if (!$this->editions->contains($edition)) {
            $this->editions->add($edition);
            $edition->setWork($this);
        }

        return $this;
    }

    public function removeEdition(Edition $edition): static
    {
        if ($this->editions->removeElement($edition)) {
            // set the owning side to null (unless already changed)
            if ($edition->getWork() === $this) {
                $edition->setWork(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, WorkContributor>
     */
    public function getWorkContributors(): Collection
    {
        return $this->workContributors;
    }

    public function addWorkContributor(WorkContributor $workContributor): static
    {
        if (!$this->workContributors->contains($workContributor)) {
            $this->workContributors->add($workContributor);
            $workContributor->setWork($this);
        }

        return $this;
    }

    public function removeWorkContributor(WorkContributor $workContributor): static
    {
        if ($this->workContributors->removeElement($workContributor)) {
            // set the owning side to null (unless already changed)
            if ($workContributor->getWork() === $this) {
                $workContributor->setWork(null);
            }
        }

        return $this;
    }
}
