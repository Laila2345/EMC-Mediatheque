<?php

namespace App\Entity;

use App\Repository\InterSiteTransferRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InterSiteTransferRepository::class)]
class InterSiteTransfer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $requestedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(length: 30)]
    private ?string $status = null;

    #[ORM\ManyToOne(inversedBy: 'interSiteTransfers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    #[ORM\ManyToOne(inversedBy: 'outgoingTransfers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?LibrarySite $sourceSite = null;

    #[ORM\ManyToOne(inversedBy: 'incomingTransfers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?LibrarySite $destinationSite = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequestedAt(): ?\DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): static
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function setShippedAt(?\DateTimeImmutable $shippedAt): static
    {
        $this->shippedAt = $shippedAt;

        return $this;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(?\DateTimeImmutable $receivedAt): static
    {
        $this->receivedAt = $receivedAt;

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

    public function getCopy(): ?Copy
    {
        return $this->copy;
    }

    public function setCopy(?Copy $copy): static
    {
        $this->copy = $copy;

        return $this;
    }

    public function getSourceSite(): ?LibrarySite
    {
        return $this->sourceSite;
    }

    public function setSourceSite(?LibrarySite $sourceSite): static
    {
        $this->sourceSite = $sourceSite;

        return $this;
    }

    public function getDestinationSite(): ?LibrarySite
    {
        return $this->destinationSite;
    }

    public function setDestinationSite(?LibrarySite $destinationSite): static
    {
        $this->destinationSite = $destinationSite;

        return $this;
    }
}
