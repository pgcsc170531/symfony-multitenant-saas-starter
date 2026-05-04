<?php

namespace App\Entity\Tenant;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'invoice_item')]
class InvoiceItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $amount = null; // Price * Quantity

    #[ORM\Column(type: 'integer')]
    private ?int $quantity = 1;

    // Snapshot field for the item name at the exact time of sale
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    // RELATIONSHIPS

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'invoice_id', nullable: false, onDelete: 'CASCADE')]
    private ?Invoice $invoice = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'product_id', nullable: true)]
    private ?Product $product = null;

    // GETTERS & SETTERS
    public function getId(): ?int { return $this->id; }

    public function getAmount(): ?string { return $this->amount; }
    public function setAmount(string $amount): static { $this->amount = $amount; return $this; }

    public function getQuantity(): ?int { return $this->quantity; }
    public function setQuantity(int $quantity): static { $this->quantity = $quantity; return $this; }

    public function getInvoice(): ?Invoice { return $this->invoice; }
    public function setInvoice(?Invoice $invoice): static { $this->invoice = $invoice; return $this; }

    public function getProduct(): ?Product { return $this->product; }
    public function setProduct(?Product $product): static { $this->product = $product; return $this; }

    public function getDescription(): string
    {
        // 1. Return the saved snapshot if it exists (Fastest & Most Accurate for historical receipts)
        if ($this->description) {
            return $this->description;
        }

        // 2. Fallback logic
        if ($this->product) {
            return $this->product->getName() . ' (x' . $this->quantity . ')';
        }
        
        return 'Unknown Item';
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }
}