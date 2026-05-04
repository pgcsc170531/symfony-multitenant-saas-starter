<?php

namespace App\Entity\Tenant;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'invoice')]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'invoice_number', length: 50, unique: true)]
    private ?string $invoiceNumber = null;

    #[ORM\Column(name: 'total_amount', type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $totalAmount = '0.00';

    #[ORM\Column(name: 'paid_amount', type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $paidAmount = '0.00';

    #[ORM\Column(name: 'discount_applied', type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $discountApplied = '0.00';

    #[ORM\Column(name: 'status', length: 20)]
    private ?string $status = 'UNPAID'; // UNPAID, PARTIAL, PAID

    #[ORM\Column(name: 'created_at')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(length: 20, options: ['default' => 'RETAIL'])]
    private ?string $type = 'RETAIL';

    // === SNAPSHOT FIELDS (Store Details at time of sale) ===
    #[ORM\Column(name: 'store_name', length: 255, nullable: true)]
    private ?string $storeName = null;

    #[ORM\Column(name: 'store_address', length: 255, nullable: true)]
    private ?string $storeAddress = null;

    #[ORM\Column(name: 'store_logo', length: 255, nullable: true)]
    private ?string $storeLogo = null; 

    #[ORM\Column(name: 'store_phone', length: 50, nullable: true)]
    private ?string $storePhone = null;

    // === BUYER INFO ===
    #[ORM\Column(name: 'buyer_name', length: 255, nullable: true)]
    private ?string $buyerName = null;

    #[ORM\Column(name: 'buyer_phone', length: 20, nullable: true)]
    private ?string $buyerPhone = null;

    // === RELATIONSHIPS ===
    #[ORM\OneToMany(mappedBy: 'invoice', targetEntity: InvoiceItem::class, cascade: ['persist', 'remove'])]
    private Collection $items;

    #[ORM\OneToMany(mappedBy: 'invoice', targetEntity: Payment::class, cascade: ['persist', 'remove'])]
    private Collection $payments;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->invoiceNumber = strtoupper(uniqid('INV-'));
    }

    // GETTERS & SETTERS
    public function getId(): ?int { return $this->id; }
    
    public function getType(): ?string { return $this->type; }
    public function setType(string $type): static { $this->type = $type; return $this; }

    public function getInvoiceNumber(): ?string { return $this->invoiceNumber; }
    public function setInvoiceNumber(string $invoiceNumber): static { $this->invoiceNumber = $invoiceNumber; return $this; }

    public function getTotalAmount(): ?string { return $this->totalAmount; }
    public function setTotalAmount(string $totalAmount): static { $this->totalAmount = $totalAmount; return $this; }

    public function getPaidAmount(): ?string { return $this->paidAmount; }
    public function setPaidAmount(string $paidAmount): static { $this->paidAmount = $paidAmount; return $this; }

    public function getStatus(): ?string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }

    public function getBuyerName(): ?string { return $this->buyerName; }
    public function setBuyerName(?string $buyerName): static { $this->buyerName = $buyerName; return $this; }

    public function getBuyerPhone(): ?string { return $this->buyerPhone; }
    public function setBuyerPhone(?string $buyerPhone): static { $this->buyerPhone = $buyerPhone; return $this; }

    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }

    public function getDiscountApplied(): ?string { return $this->discountApplied; }
    public function setDiscountApplied(string $discountApplied): static { $this->discountApplied = $discountApplied; return $this; }

    public function getStoreName(): ?string { return $this->storeName; }
    public function setStoreName(?string $storeName): static { $this->storeName = $storeName; return $this; }

    public function getStoreAddress(): ?string { return $this->storeAddress; }
    public function setStoreAddress(?string $storeAddress): static { $this->storeAddress = $storeAddress; return $this; }

    public function getStoreLogo(): ?string { return $this->storeLogo; }
    public function setStoreLogo(?string $storeLogo): static { $this->storeLogo = $storeLogo; return $this; }

    public function getStorePhone(): ?string { return $this->storePhone; }
    public function setStorePhone(?string $storePhone): static { $this->storePhone = $storePhone; return $this; }

    public function getItems(): Collection { return $this->items; }
    public function addItem(InvoiceItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setInvoice($this);
        }
        return $this;
    }

    public function getPayments(): Collection { return $this->payments; }

    public function getBalanceDue(): float { return (float)$this->totalAmount - (float)$this->paidAmount; }
    public function isPaid(): bool { return $this->status === 'PAID'; }
}