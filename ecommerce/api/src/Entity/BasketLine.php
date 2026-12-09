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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\State\BasketLineChangeProcessor;
use Silverback\EcommerceBundle\State\BasketLinePostProcessor;
use Silverback\EcommerceBundle\State\BasketLinePostProvider;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_basket_line')]
#[ORM\UniqueConstraint(columns: ['basket_id', 'variant_id'])]
#[ApiResource(
    operations: [
        new Get(),
        new Post(
            uriTemplate: '/baskets/{basketId}/lines',
            uriVariables: ['basketId' => new Link(toProperty: 'basket', fromClass: Basket::class)],
            read: true,
            denormalizationContext: ['groups' => ['basket_line:write', 'basket_line:create'], 'denormalize_throw_on_relation_not_found' => false],
            provider: BasketLinePostProvider::class,
            processor: BasketLinePostProcessor::class,
        ),
        new Patch(processor: BasketLineChangeProcessor::class),
        new Delete(processor: BasketLineChangeProcessor::class),
    ],
    normalizationContext: ['groups' => ['basket_line:read']],
    denormalizationContext: ['groups' => ['basket_line:write']],
)]
class BasketLine
{
    use IdTrait;

    public const int MAX_QUANTITY = 99;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Basket $basket;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'This variant is not available.')]
    #[Groups(['basket:read', 'basket_line:read', 'basket_line:create'])]
    private ?ProductVariant $variant;

    #[ORM\Column]
    #[Assert\GreaterThanOrEqual(value: 1, message: 'Choose at least one.')]
    #[Assert\LessThanOrEqual(value: self::MAX_QUANTITY, message: 'You can buy up to {{ compared_value }} of each item.')]
    #[Groups(['basket:read', 'basket_line:read', 'basket_line:write'])]
    private int $quantity;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Basket $basket, ?ProductVariant $variant = null, int $quantity = 1)
    {
        $this->basket = $basket;
        $this->variant = $variant;
        $this->quantity = $quantity;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getBasket(): Basket
    {
        return $this->basket;
    }

    public function getVariant(): ?ProductVariant
    {
        return $this->variant;
    }

    public function setVariant(?ProductVariant $variant): void
    {
        $this->variant = $variant;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): void
    {
        $this->quantity = $quantity;
    }

    #[Groups(['basket:read', 'basket_line:read'])]
    public function getTitle(): ?string
    {
        return $this->variant?->getProduct()?->getTitle();
    }

    #[Groups(['basket:read', 'basket_line:read'])]
    public function getFormat(): ?string
    {
        return $this->variant?->getFormat();
    }

    #[Groups(['basket:read', 'basket_line:read'])]
    public function getUnitPrice(): int
    {
        return $this->variant?->getPrice() ?? 0;
    }

    #[Groups(['basket:read', 'basket_line:read'])]
    public function getTotal(): int
    {
        return $this->getUnitPrice() * $this->quantity;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    #[Assert\Callback]
    public function validateVariantIsAvailable(ExecutionContextInterface $context): void
    {
        if (null !== $this->variant && !$this->variant->isAvailable()) {
            $context->buildViolation('This variant is not available.')->atPath('variant')->addViolation();
        }
    }
}
