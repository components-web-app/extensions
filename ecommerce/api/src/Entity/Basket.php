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
use ApiPlatform\Metadata\Post;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Model\CouponCode;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\State\ApplyCouponProcessor;
use Silverback\EcommerceBundle\State\BasketPostProcessor;
use Silverback\EcommerceBundle\State\BasketPostProvider;
use Silverback\EcommerceBundle\State\CurrentBasketProvider;
use Silverback\EcommerceBundle\State\RemoveCouponProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_basket')]
#[ApiResource(
    operations: [
        new Get(),
        new Get(
            uriTemplate: '/baskets/current',
            routePriority: 1,
            normalizationContext: ['groups' => ['basket:read'], 'item_uri_template' => '/baskets/{id}'],
            provider: CurrentBasketProvider::class,
        ),
        new Post(read: true, deserialize: false, provider: BasketPostProvider::class, processor: BasketPostProcessor::class),
        new Post(
            uriTemplate: '/baskets/{id}/coupon',
            uriVariables: ['id' => new Link(fromClass: Basket::class)],
            status: 200,
            input: CouponCode::class,
            read: true,
            throwOnNotFound: true,
            processor: ApplyCouponProcessor::class,
        ),
        new Delete(
            uriTemplate: '/baskets/{id}/coupon',
            uriVariables: ['id' => new Link(fromClass: Basket::class)],
            processor: RemoveCouponProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['basket:read']],
)]
class Basket
{
    use IdTrait;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $tokenHash = null;

    #[ORM\OneToOne(targetEntity: CustomerInterface::class)]
    #[ORM\JoinColumn(unique: true, nullable: true, onDelete: 'CASCADE')]
    private ?CustomerInterface $customer = null;

    /**
     * @var Collection<int, BasketLine>
     */
    #[ORM\OneToMany(targetEntity: BasketLine::class, mappedBy: 'basket', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    #[Groups(['basket:read'])]
    private Collection $lines;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Coupon $coupon = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 3)]
        #[Groups(['basket:read'])]
        private string $currency,
    ) {
        $this->lines = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getTokenHash(): ?string
    {
        return $this->tokenHash;
    }

    public function setTokenHash(?string $tokenHash): void
    {
        $this->tokenHash = $tokenHash;
    }

    public function getCustomer(): ?CustomerInterface
    {
        return $this->customer;
    }

    public function assignTo(CustomerInterface $customer): void
    {
        $this->customer = $customer;
        $this->tokenHash = null;
    }

    /**
     * @return Collection<int, BasketLine>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /**
     * @return BasketLine the line added, or the basket's line for that variant when it already has one
     */
    public function addLine(BasketLine $line): BasketLine
    {
        foreach ($this->lines as $existing) {
            if ($existing->getVariant() === $line->getVariant()) {
                return $existing;
            }
        }
        $this->lines->add($line);

        return $line;
    }

    public function removeLine(BasketLine $line): void
    {
        $this->lines->removeElement($line);
    }

    public function getCoupon(): ?Coupon
    {
        return $this->coupon;
    }

    public function applyCoupon(?Coupon $coupon): void
    {
        $this->coupon = $coupon;
    }

    public function absorb(self $other): void
    {
        $this->coupon = $other->getCoupon() ?? $this->coupon;
        foreach ($other->getLines() as $line) {
            $variant = $line->getVariant();
            if (null !== $variant) {
                $this->addLine(new BasketLine($this, $variant));
            }
        }
    }

    #[Groups(['basket:read'])]
    public function getSubtotal(): int
    {
        $subtotal = 0;
        foreach ($this->lines as $line) {
            $subtotal += $line->getTotal();
        }

        return $subtotal;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
