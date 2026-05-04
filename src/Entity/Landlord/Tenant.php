<?php

namespace App\Entity\Landlord;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tenant')]
#[UniqueEntity(fields: ['subdomain'], message: 'This subdomain is already being used by another store.')]
class Tenant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null; // Store or Company Name

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $customDomain = null;

    #[ORM\Column(length: 255, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 20)]
    #[Assert\Regex(
        pattern: '/^[a-z0-9]+$/',
        message: 'Subdomain can only contain lowercase letters and numbers (no spaces).'
    )]
    private ?string $subdomain = null;

    #[ORM\Column(length: 255)]
    private ?string $databaseName = null;

    #[ORM\Column(length: 255)]
    private ?string $dbUser = 'root';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $dbPassword = 'root';

    #[ORM\Column(length: 255)]
    private ?string $dbHost = 'database';

    #[ORM\Column(length: 255)]
    private ?string $dbDriver = 'pdo_mysql';

    #[ORM\Column]
    private bool $isActive = true;
    
    // We will update the Agent entity next to match this
    #[ORM\ManyToOne(inversedBy: 'tenants')]
    private ?Agent $agent = null;

    #[ORM\Column(nullable: true)] 
    private ?\DateTimeImmutable $createdAt = null;
    
    // 🟢 CHANGED: "Principal" is now "Owner"
    #[ORM\Column(length: 255)]
    private ?string $ownerName = null;

    #[ORM\Column(length: 255)]
    private ?string $ownerEmail = null;

    #[ORM\Column(length: 255)]
    private ?string $ownerPassword = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ["default" => 0])]
    private ?string $walletBalance = '0.00';

    #[ORM\OneToOne(mappedBy: 'tenant', targetEntity: Subscription::class, cascade: ['persist', 'remove'])]
    private ?Subscription $subscription = null;

    #[ORM\OneToMany(mappedBy: 'tenant', targetEntity: SubscriptionPayment::class)]
    private Collection $subscriptionPayments;

    #[ORM\OneToMany(mappedBy: 'tenant', targetEntity: WalletTransaction::class)]
    private Collection $walletTransactions;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->subscriptionPayments = new ArrayCollection();
        $this->walletTransactions = new ArrayCollection();
    }

    // --- GETTERS AND SETTERS ---

    public function getId(): ?int { return $this->id; }
    public function getName(): ?string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }
    public function getSubdomain(): ?string { return $this->subdomain; }
    public function setSubdomain(string $subdomain): self { $this->subdomain = $subdomain; return $this; }
    public function getDatabaseName(): ?string { return $this->databaseName; }
    public function setDatabaseName(string $databaseName): self { $this->databaseName = $databaseName; return $this; }
    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): self { $this->isActive = $isActive; return $this; }
    public function getDbUser(): ?string { return $this->dbUser; }
    public function setDbUser(string $dbUser): self { $this->dbUser = $dbUser; return $this; }
    public function getDbPassword(): ?string { return $this->dbPassword; }
    public function setDbPassword(?string $dbPassword): self { $this->dbPassword = $dbPassword; return $this; }
    public function getDbHost(): ?string { return $this->dbHost; }
    public function setDbHost(string $dbHost): self { $this->dbHost = $dbHost; return $this; }
    public function getDbDriver(): ?string { return $this->dbDriver; }
    public function setDbDriver(string $dbDriver): self { $this->dbDriver = $dbDriver; return $this; }
    
    public function getOwnerName(): ?string { return $this->ownerName; }
    public function setOwnerName(string $ownerName): self { $this->ownerName = $ownerName; return $this; }
    public function getOwnerEmail(): ?string { return $this->ownerEmail; }
    public function setOwnerEmail(string $ownerEmail): self { $this->ownerEmail = $ownerEmail; return $this; }
    public function getOwnerPassword(): ?string { return $this->ownerPassword; }
    public function setOwnerPassword(string $ownerPassword): self { $this->ownerPassword = $ownerPassword; return $this; }
    
    public function getAgent(): ?Agent { return $this->agent; }
    public function setAgent(?Agent $agent): self { $this->agent = $agent; return $this; }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }
    public function getCustomDomain(): ?string { return $this->customDomain; }
    public function setCustomDomain(?string $customDomain): self { $this->customDomain = $customDomain; return $this; }

    public function getWalletBalance(): ?string { return $this->walletBalance; }
    public function setWalletBalance(string $walletBalance): static { $this->walletBalance = $walletBalance; return $this; }

    public function getSubscription(): ?Subscription { return $this->subscription; }
    public function setSubscription(Subscription $subscription): static
    {
        if ($subscription->getTenant() !== $this) {
            $subscription->setTenant($this);
        }
        $this->subscription = $subscription;
        return $this;
    }

    /**
     * @return Collection<int, SubscriptionPayment>
     */
    public function getSubscriptionPayments(): Collection { return $this->subscriptionPayments; }

    /**
     * @return Collection<int, WalletTransaction>
     */
    public function getWalletTransactions(): Collection { return $this->walletTransactions; }
}