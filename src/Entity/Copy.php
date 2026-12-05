<?php

namespace App\Entity;

use App\Repository\CopyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CopyRepository::class)]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $inventorycode = null;

    #[ORM\Column(length: 30)]
    private ?string $status = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acquisitionDate = null;

    #[ORM\Column(length: 30)]
    private ?string $physicalCondition = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Edition $edition = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    private ?LibrarySite $librarySite = null;

    /**
     * @var Collection<int, Loan>
     */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'copy')]
    private Collection $loans;

    /**
     * @var Collection<int, InterSiteTransfer>
     */
    #[ORM\OneToMany(targetEntity: InterSiteTransfer::class, mappedBy: 'copy')]
    private Collection $interSiteTransfers;

    public function __construct()
    {
        $this->loans = new ArrayCollection();
        $this->interSiteTransfers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInventorycode(): ?string
    {
        return $this->inventorycode;
    }

    public function setInventorycode(string $inventorycode): static
    {
        $this->inventorycode = $inventorycode;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAcquisitionDate(): ?\DateTimeImmutable
    {
        return $this->acquisitionDate;
    }

    public function setAcquisitionDate(?\DateTimeImmutable $acquisitionDate): static
    {
        $this->acquisitionDate = $acquisitionDate;

        return $this;
    }

    public function getPhysicalCondition(): ?string
    {
        return $this->physicalCondition;
    }

    public function setPhysicalCondition(string $physicalCondition): static
    {
        $this->physicalCondition = $physicalCondition;

        return $this;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getLibrarySite(): ?LibrarySite
    {
        return $this->librarySite;
    }

    public function setLibrarySite(?LibrarySite $librarySite): static
    {
        $this->librarySite = $librarySite;

        return $this;
    }

    /**
     * @return Collection<int, Loan>
     */
    public function getLoans(): Collection
    {
        return $this->loans;
    }

    public function addLoan(Loan $loan): static
    {
        if (!$this->loans->contains($loan)) {
            $this->loans->add($loan);
            $loan->setCopy($this);
        }

        return $this;
    }

    public function removeLoan(Loan $loan): static
    {
        if ($this->loans->removeElement($loan)) {
            // set the owning side to null (unless already changed)
            if ($loan->getCopy() === $this) {
                $loan->setCopy(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, InterSiteTransfer>
     */
    public function getInterSiteTransfers(): Collection
    {
        return $this->interSiteTransfers;
    }

    public function addInterSiteTransfer(InterSiteTransfer $interSiteTransfer): static
    {
        if (!$this->interSiteTransfers->contains($interSiteTransfer)) {
            $this->interSiteTransfers->add($interSiteTransfer);
            $interSiteTransfer->setCopy($this);
        }

        return $this;
    }

    public function removeInterSiteTransfer(InterSiteTransfer $interSiteTransfer): static
    {
        if ($this->interSiteTransfers->removeElement($interSiteTransfer)) {
            // set the owning side to null (unless already changed)
            if ($interSiteTransfer->getCopy() === $this) {
                $interSiteTransfer->setCopy(null);
            }
        }

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->inventorycode;
    }
}
