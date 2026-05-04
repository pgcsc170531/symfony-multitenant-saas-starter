<?php

namespace App\Entity\Tenant;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'store_setting')]
class StoreSetting
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255)]
    private ?string $subdomain = null;

    // 🚀 FIXED: Explicitly set the column name to snake_case
    #[ORM\Column(name: 'landlord_tenant_id', nullable: true)]
    private ?int $landlordTenantId = null;

    // 🚀 FIXED: Explicitly set the column name to snake_case
    #[ORM\Column(name: 'primary_color', length: 50, nullable: true)]
    private ?string $primaryColor = '#000000';

    // 🚀 FIXED: Explicitly set the column name to snake_case
    #[ORM\Column(name: 'logo_filename', length: 255, nullable: true)]
    private ?string $logoFilename = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getSubdomain(): ?string
    {
        return $this->subdomain;
    }

    public function setSubdomain(string $subdomain): static
    {
        $this->subdomain = $subdomain;
        return $this;
    }

    public function getLandlordTenantId(): ?int
    {
        return $this->landlordTenantId;
    }

    public function setLandlordTenantId(?int $landlordTenantId): static
    {
        $this->landlordTenantId = $landlordTenantId;
        return $this;
    }

    public function getPrimaryColor(): ?string
    {
        return $this->primaryColor;
    }

    public function setPrimaryColor(?string $primaryColor): static
    {
        $this->primaryColor = $primaryColor;
        return $this;
    }

    public function getLogoFilename(): ?string
    {
        return $this->logoFilename;
    }

    public function setLogoFilename(?string $logoFilename): static
    {
        $this->logoFilename = $logoFilename;
        return $this;
    }
}