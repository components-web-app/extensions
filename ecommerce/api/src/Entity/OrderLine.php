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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Import\AllocationSnapshot;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Money\LargestRemainder;
use Silverback\EcommerceBundle\Serializer\AdminOrderContextBuilder;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order_line')]
class OrderLine
{
    use IdTrait;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column]
    private int $position;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ProductVariant $variant;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private string $sku;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private string $title;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private string $format;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $unitPrice;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $quantity;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $discount;

    /**
     * @var Collection<int, OrderLineAllocation>
     */
    #[ORM\OneToMany(targetEntity: OrderLineAllocation::class, mappedBy: 'line', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private Collection $allocations;

    public function __construct(Order $order, int $position, ProductVariant $variant, int $quantity, int $discount)
    {
        $this->initialise($order, $position, $variant, $variant->getSku(), (string) $variant->getProduct()?->getTitle(), $variant->getFormat(), $variant->getPrice(), $quantity, $discount);

        $components = $variant->getComponents()->toArray();
        usort($components, static fn (ProductVariant $a, ProductVariant $b): int => $a->getSku() <=> $b->getSku());
        $this->allocate(array_map(
            static fn (ProductVariant $component): AllocationSnapshot => new AllocationSnapshot($component->getSku(), (string) $component->getProduct()?->getTitle(), $component->getFormat(), max(0, $component->getPrice()), $component),
            $components,
        ));
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public static function fromSnapshot(Order $order, int $position, OrderLineSnapshot $snapshot): self
    {
        $line = new \ReflectionClass(self::class)->newInstanceWithoutConstructor();
        $line->initialise($order, $position, $snapshot->variant, $snapshot->sku, $snapshot->title, $snapshot->format, $snapshot->unitPrice, $snapshot->quantity, $snapshot->discount);
        $line->allocate($snapshot->allocations);

        return $line;
    }

    private function initialise(Order $order, int $position, ?ProductVariant $variant, string $sku, string $title, string $format, int $unitPrice, int $quantity, int $discount): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('An order line needs at least one unit.');
        }
        $this->order = $order;
        $this->position = $position;
        $this->variant = $variant;
        $this->sku = $sku;
        $this->title = $title;
        $this->format = $format;
        $this->unitPrice = $unitPrice;
        $this->quantity = $quantity;
        if ($discount < 0 || $discount > $this->getSubtotal()) {
            throw new \InvalidArgumentException('A line discount must be between zero and the line subtotal.');
        }
        $this->discount = $discount;
        $this->allocations = new ArrayCollection();
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getVariant(): ?ProductVariant
    {
        return $this->variant;
    }

    #[Groups(['order:read'])]
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * @return list<OrderRefundLine>
     */
    public function getRefundLines(): array
    {
        $lines = [];
        foreach ($this->order->getRefunds() as $refund) {
            foreach ($refund->getLines() as $line) {
                if ($line->getLine() === $this) {
                    $lines[] = $line;
                }
            }
        }

        return $lines;
    }

    #[Groups(['order:read'])]
    public function getRefundedAmount(): int
    {
        return array_sum(array_map(static fn (OrderRefundLine $line): int => $line->getAmount(), $this->getRefundLines()));
    }

    /**
     * Whether nothing is left to refund on the line.
     */
    public function isReturned(): bool
    {
        return array_any($this->getRefundLines(), static fn (OrderRefundLine $line): bool => $line->getUnits() > 0);
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getUnitPrice(): int
    {
        return $this->unitPrice;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    #[Groups(['order:read'])]
    public function getSubtotal(): int
    {
        return $this->unitPrice * $this->quantity;
    }

    public function getDiscount(): int
    {
        return $this->discount;
    }

    #[Groups(['order:read'])]
    public function getTotal(): int
    {
        return $this->getSubtotal() - $this->discount;
    }

    /**
     * @return list<string>
     */
    #[Groups(['order:read'])]
    public function getComponentSkus(): array
    {
        return array_values($this->allocations->map(static fn (OrderLineAllocation $allocation): string => $allocation->getSku())->toArray());
    }

    /**
     * @return Collection<int, OrderLineAllocation>
     */
    public function getAllocations(): Collection
    {
        return $this->allocations;
    }

    /**
     * Splits the line total between the components by weight, or equally when no component has a weight.
     *
     * @param list<AllocationSnapshot> $components
     */
    private function allocate(array $components): void
    {
        if ([] === $components) {
            return;
        }
        $weights = array_map(static fn (AllocationSnapshot $component): int => $component->weight, $components);
        if (0 === array_sum($weights)) {
            $weights = array_fill(0, \count($components), 1);
        }
        $shares = LargestRemainder::allocate($this->getTotal(), $weights);
        foreach ($components as $position => $component) {
            $this->allocations->add(new OrderLineAllocation($this, $position, $component->variant, $component->sku, $component->title, $component->format, $component->weight, $shares[$position]));
        }
    }
}
