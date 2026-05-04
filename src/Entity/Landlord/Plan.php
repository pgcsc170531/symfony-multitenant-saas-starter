<?php

namespace App\Entity\Landlord;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plan')]
class Plan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null; // e.g., "Basic", "Pro"

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private ?string $price = null; // e.g., 15000.00

    #[ORM\Column(options: ["default" => false])]
    private ?bool $isTrial = false;

    // 🟢 NEW: Retail-specific limits
    #[ORM\Column(nullable: true)]
    private ?int $maxUsers = null; // Null means Unlimited cashiers

    #[ORM\Column(nullable: true)]
    private ?int $maxProducts = null; // Null means Unlimited inventory items

    #[ORM\Column(options: ["default" => 1])]
    private ?int $durationMonths = 1; // Default to Monthly billing

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, options: ["default" => 0])]
    private ?string $freeCreditAmount = '0.00'; // SMS/WhatsApp bonus

    public function getId(): ?int { return $this->id; }

    public function getName(): ?string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }

    public function getPrice(): ?string { return $this->price; }
    public function setPrice(string $price): static { $this->price = $price; return $this; }

    public function getMaxUsers(): ?int { return $this->maxUsers; }
    public function setMaxUsers(?int $maxUsers): static { $this->maxUsers = $maxUsers; return $this; }

    public function getMaxProducts(): ?int { return $this->maxProducts; }
    public function setMaxProducts(?int $maxProducts): static { $this->maxProducts = $maxProducts; return $this; }

    public function getDurationMonths(): ?int { return $this->durationMonths; }
    public function setDurationMonths(int $durationMonths): static { $this->durationMonths = $durationMonths; return $this; }

    public function isTrial(): ?bool { return $this->isTrial; }
    public function setIsTrial(bool $isTrial): static { $this->isTrial = $isTrial; return $this; }

    public function getFreeCreditAmount(): ?string { return $this->freeCreditAmount; }
    public function setFreeCreditAmount(string $freeCreditAmount): static { $this->freeCreditAmount = $freeCreditAmount; return $this; }
}