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

use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Coupon\CouponType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_coupon')]
#[UniqueEntity('code')]
#[ApiResource(
    operations: [
        new GetCollection(
            order: ['code' => 'ASC'],
            parameters: [
                'search' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new PartialSearchFilter(),
                    property: 'code',
                    description: 'Matches part of the code, whatever the case.',
                    constraints: [new Assert\Type('string')],
                ),
                'order[:property]' => new QueryParameter(
                    filter: new SortFilter(),
                    properties: ['code', 'startsAt', 'endsAt'],
                    description: 'Sorts by code, startsAt or endsAt, asc or desc. The default is code asc.',
                    constraints: [new Assert\Choice(choices: ['asc', 'desc', 'ASC', 'DESC'], message: 'Use asc or desc.')],
                ),
            ],
        ),
        new Get(),
        new Post(),
        new Patch(),
        new Delete(),
    ],
    normalizationContext: ['groups' => ['coupon:read']],
    denormalizationContext: ['groups' => ['coupon:write']],
    security: "is_granted('ROLE_ADMIN')",
)]
class Coupon
{
    use IdTrait;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    #[Groups(['coupon:read', 'coupon:write'])]
    private string $code = '';

    #[ORM\Column(length: 16, enumType: CouponType::class)]
    #[Groups(['coupon:read', 'coupon:write'])]
    private CouponType $type = CouponType::Percentage;

    #[ORM\Column]
    #[Groups(['coupon:read', 'coupon:write'])]
    private int $value = 0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Groups(['coupon:read', 'coupon:write'])]
    private int $minimumSubtotal = 0;

    /**
     * @var Collection<int, ProductVariant>
     */
    #[ORM\ManyToMany(targetEntity: ProductVariant::class)]
    #[ORM\JoinTable(name: 'ecommerce_coupon_variant')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[ApiProperty(readableLink: false, writableLink: false)]
    #[Groups(['coupon:read', 'coupon:write'])]
    private Collection $variants;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    #[Groups(['coupon:read', 'coupon:write'])]
    private ?int $usageLimit = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    #[Groups(['coupon:read', 'coupon:write'])]
    private ?int $usageLimitPerCustomer = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['coupon:read', 'coupon:write'])]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['coupon:read', 'coupon:write'])]
    private ?\DateTimeImmutable $endsAt = null;

    public function __construct()
    {
        $this->variants = new ArrayCollection();
    }

    public static function normaliseCode(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = self::normaliseCode($code);
    }

    public function getType(): CouponType
    {
        return $this->type;
    }

    public function setType(CouponType $type): void
    {
        $this->type = $type;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function setValue(int $value): void
    {
        $this->value = $value;
    }

    public function getMinimumSubtotal(): int
    {
        return $this->minimumSubtotal;
    }

    public function setMinimumSubtotal(int $minimumSubtotal): void
    {
        $this->minimumSubtotal = $minimumSubtotal;
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function getVariants(): Collection
    {
        return $this->variants;
    }

    public function addVariant(ProductVariant $variant): void
    {
        if (!$this->variants->contains($variant)) {
            $this->variants->add($variant);
        }
    }

    public function removeVariant(ProductVariant $variant): void
    {
        $this->variants->removeElement($variant);
    }

    public function getUsageLimit(): ?int
    {
        return $this->usageLimit;
    }

    public function setUsageLimit(?int $usageLimit): void
    {
        $this->usageLimit = $usageLimit;
    }

    public function getUsageLimitPerCustomer(): ?int
    {
        return $this->usageLimitPerCustomer;
    }

    public function setUsageLimitPerCustomer(?int $usageLimitPerCustomer): void
    {
        $this->usageLimitPerCustomer = $usageLimitPerCustomer;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return self::readUtc($this->startsAt);
    }

    public function setStartsAt(?\DateTimeImmutable $startsAt): void
    {
        $this->startsAt = self::toUtc($startsAt);
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return self::readUtc($this->endsAt);
    }

    public function setEndsAt(?\DateTimeImmutable $endsAt): void
    {
        $this->endsAt = self::toUtc($endsAt);
    }

    public function appliesTo(?ProductVariant $variant): bool
    {
        return null !== $variant && ($this->variants->isEmpty() || $this->variants->contains($variant));
    }

    public function eligibleAmount(Basket $basket): int
    {
        $amount = 0;
        foreach ($basket->getLines() as $line) {
            if ($this->appliesTo($line->getVariant())) {
                $amount += $line->getTotal();
            }
        }

        return $amount;
    }

    public function discountFor(Basket $basket): int
    {
        $eligible = $this->eligibleAmount($basket);
        $discount = match ($this->type) {
            CouponType::Percentage => intdiv($eligible * $this->value + 99, 100),
            CouponType::Fixed => $this->value,
        };

        return max(0, min($discount, $eligible));
    }

    #[Assert\Callback]
    public function validateValue(ExecutionContextInterface $context): void
    {
        if (CouponType::Percentage === $this->type && ($this->value < 1 || $this->value > 100)) {
            $context->buildViolation('A percentage must be between 1 and 100.')->atPath('value')->addViolation();
        }
        if (CouponType::Fixed === $this->type && $this->value < 1) {
            $context->buildViolation('A fixed amount must be more than zero.')->atPath('value')->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateWindow(ExecutionContextInterface $context): void
    {
        $startsAt = $this->getStartsAt();
        $endsAt = $this->getEndsAt();
        if (null !== $startsAt && null !== $endsAt && $endsAt <= $startsAt) {
            $context->buildViolation('The end must be after the start.')->atPath('endsAt')->addViolation();
        }
    }

    private static function toUtc(?\DateTimeImmutable $time): ?\DateTimeImmutable
    {
        return $time?->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * The window is saved as UTC wall-clock time, which Doctrine reads back in PHP's default timezone.
     */
    private static function readUtc(?\DateTimeImmutable $time): ?\DateTimeImmutable
    {
        return null === $time ? null : new \DateTimeImmutable($time->format('Y-m-d H:i:s.u'), new \DateTimeZone('UTC'));
    }
}
