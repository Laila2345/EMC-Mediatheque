<?php

namespace App\Entity;

use App\Repository\LibrarySiteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LibrarySiteRepository::class)]
class LibrarySite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private ?string $code = null;

    #[ORM\Column(length: 150)]
    private ?string $name = null;

    #[ORM\Column(length: 255)]
    private ?string $address = null;

    #[ORM\Column(length: 100)]
    private ?string $city = null;

    #[ORM\Column]
    private ?bool $isActive = null;

    /**
     * @var Collection<int, Copy>
     */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'librarySite')]
    private Collection $copies;

    /**
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'pickupSite')]
    private Collection $reservations;

    /**
     * @var Collection<int, InterSiteTransfer>
     */
    #[ORM\OneToMany(targetEntity: InterSiteTransfer::class, mappedBy: 'sourceSite')]
    private Collection $outgoingTransfers;

    /**
     * @var Collection<int, InterSiteTransfer>
     */
    #[ORM\OneToMany(targetEntity: InterSiteTransfer::class, mappedBy: 'destinationSite')]
    private Collection $incomingTransfers;

    public function __construct()
    {
        $this->copies = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $this->outgoingTransfers = new ArrayCollection();
        $this->incomingTransfers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    /**
     * @return Collection<int, Copy>
     */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    public function addCopy(Copy $copy): static
    {
        if (!$this->copies->contains($copy)) {
            $this->copies->add($copy);
            $copy->setLibrarySite($this);
        }

        return $this;
    }

    public function removeCopy(Copy $copy): static
    {
        if ($this->copies->removeElement($copy)) {
            // set the owning side to null (unless already changed)
            if ($copy->getLibrarySite() === $this) {
                $copy->setLibrarySite(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Reservation>
     */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addReservation(Reservation $reservation): static
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
            $reservation->setPickupSite($this);
        }

        return $this;
    }

    public function removeReservation(Reservation $reservation): static
    {
        if ($this->reservations->removeElement($reservation)) {
            // set the owning side to null (unless already changed)
            if ($reservation->getPickupSite() === $this) {
                $reservation->setPickupSite(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, InterSiteTransfer>
     */
    public function getOutgoingTransfers(): Collection
    {
        return $this->outgoingTransfers;
    }

    public function addOutgoingTransfer(InterSiteTransfer $outgoingTransfer): static
    {
        if (!$this->outgoingTransfers->contains($outgoingTransfer)) {
            $this->outgoingTransfers->add($outgoingTransfer);
            $outgoingTransfer->setSourceSite($this);
        }

        return $this;
    }

    public function removeOutgoingTransfer(InterSiteTransfer $outgoingTransfer): static
    {
        if ($this->outgoingTransfers->removeElement($outgoingTransfer)) {
            // set the owning side to null (unless already changed)
            if ($outgoingTransfer->getSourceSite() === $this) {
                $outgoingTransfer->setSourceSite(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, InterSiteTransfer>
     */
    public function getIncomingTransfers(): Collection
    {
        return $this->incomingTransfers;
    }

    public function addIncomingTransfer(InterSiteTransfer $incomingTransfer): static
    {
        if (!$this->incomingTransfers->contains($incomingTransfer)) {
            $this->incomingTransfers->add($incomingTransfer);
            $incomingTransfer->setDestinationSite($this);
        }

        return $this;
    }

    public function removeIncomingTransfer(InterSiteTransfer $incomingTransfer): static
    {
        if ($this->incomingTransfers->removeElement($incomingTransfer)) {
            // set the owning side to null (unless already changed)
            if ($incomingTransfer->getDestinationSite() === $this) {
                $incomingTransfer->setDestinationSite(null);
            }
        }

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
