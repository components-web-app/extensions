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

use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Money\LargestRemainder;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * What one refund gave back for one order line.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order_refund_line')]
class OrderRefundLine
{
    use IdTrait;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OrderRefund $refund;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OrderLine $line;

    #[ORM\Column]
    private int $position;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $amount;

    /**
     * The line's copies once nothing is left to refund on it, and 0 for money back on copies the customer keeps.
     */
    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $units;

    /**
     * The amount split between a bundle line's components, in their order.
     *
     * @var list<int>
     */
    #[ORM\Column(type: 'json')]
    private array $allocations;

    public function __construct(OrderRefund $refund, OrderLine $line, int $amount, int $units)
    {
        $this->refund = $refund;
        $this->line = $line;
        $this->position = $line->getPosition();
        $this->amount = $amount;
        $this->units = $units;
        $left = [];
        foreach ($line->getAllocations() as $allocation) {
            $left[] = $allocation->getAmount();
        }
        foreach ($line->getRefundLines() as $earlier) {
            foreach ($earlier->allocations as $index => $refunded) {
                $left[$index] -= $refunded;
            }
        }
        $this->allocations = [] === $left ? [] : array_values(LargestRemainder::allocate($amount, $left));
    }

    public function getRefund(): OrderRefund
    {
        return $this->refund;
    }

    public function getLine(): OrderLine
    {
        return $this->line;
    }

    #[Groups(['order:read'])]
    public function getTitle(): string
    {
        return $this->line->getTitle();
    }

    #[Groups(['order:read'])]
    public function getFormat(): string
    {
        return $this->line->getFormat();
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getUnits(): int
    {
        return $this->units;
    }

    /**
     * @return list<int>
     */
    public function getAllocations(): array
    {
        return $this->allocations;
    }
}
