<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Validator\BundleMembership;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_product_variant')]
#[UniqueEntity('sku')]
#[BundleMembership]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['variant:read']],
    denormalizationContext: ['groups' => ['variant:write']],
)]
class ProductVariant
{
    use IdTrait;

    #[ORM\ManyToOne(targetEntity: AbstractProduct::class, inversedBy: 'variants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    #[Groups(['variant:read', 'variant:write'])]
    private ?AbstractProduct $product = null;

    #[ORM\Column(unique: true)]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'variant:read', 'variant:write'])]
    private string $sku = '';

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'variant:read', 'variant:write'])]
    private string $format = '';

    #[ORM\Column]
    #[Assert\Positive]
    #[Groups(['product:read', 'variant:read', 'variant:write'])]
    private int $price = 0;

    #[ORM\Column(options: ['default' => true])]
    #[Groups(['product:read', 'variant:read', 'variant:write'])]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    #[ApiProperty(security: "is_granted('ROLE_ADMIN')")]
    #[Groups(['product:read', 'variant:read', 'variant:write'])]
    private ?string $filePath = null;

    /**
     * @var Collection<int, ProductVariant>
     */
    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'ecommerce_product_variant_component')]
    #[ORM\InverseJoinColumn(name: 'component_id')]
    #[ApiProperty(readableLink: false, writableLink: false)]
    #[Groups(['variant:read', 'variant:write'])]
    private Collection $components;

    public function __construct()
    {
        $this->components = new ArrayCollection();
    }

    public function getProduct(): ?AbstractProduct
    {
        return $this->product;
    }

    public function setProduct(?AbstractProduct $product): void
    {
        $this->product = $product;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function setSku(string $sku): void
    {
        $this->sku = $sku;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function setFormat(string $format): void
    {
        $this->format = $format;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function setPrice(int $price): void
    {
        $this->price = $price;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    /**
     * Whether it can be bought: it and its product are both active.
     */
    public function isAvailable(): bool
    {
        return $this->active && true === $this->product?->isActive();
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }

    public function setFilePath(?string $filePath): void
    {
        $this->filePath = $filePath;
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function getComponents(): Collection
    {
        return $this->components;
    }

    public function addComponent(self $component): void
    {
        if (!$this->components->contains($component)) {
            $this->components->add($component);
        }
    }

    public function removeComponent(self $component): void
    {
        $this->components->removeElement($component);
    }

    /**
     * A bundle's revenue is shared between its components by their list prices, so they need a price to share by, and
     * a bundle is made of plain variants only.
     */
    #[Assert\Callback]
    public function validateComponents(ExecutionContextInterface $context): void
    {
        if ($this->components->isEmpty()) {
            return;
        }
        $problem = null;
        $priced = false;
        foreach ($this->components as $component) {
            if ($component === $this) {
                $problem = 'A bundle cannot include itself.';
                break;
            }
            if (!$component->getComponents()->isEmpty()) {
                $problem = 'A bundle cannot include another bundle.';
                break;
            }
            $priced = $priced || $component->getPrice() > 0;
        }
        $problem ??= $priced ? null : 'A bundle needs at least one component with a price, to share its revenue by.';
        if (null !== $problem) {
            $context->buildViolation($problem)->atPath('components')->addViolation();
        }
    }
}
