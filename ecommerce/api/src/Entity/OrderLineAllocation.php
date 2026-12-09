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
use Silverback\EcommerceBundle\Serializer\AdminOrderContextBuilder;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * The share of a bundle line's revenue credited to one of its component variants, fixed at the time of sale.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order_line_allocation')]
class OrderLineAllocation
{
    use IdTrait;

    #[ORM\ManyToOne(inversedBy: 'allocations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OrderLine $line;

    #[ORM\Column]
    private int $position;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ProductVariant $variant;

    #[ORM\Column]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private string $sku;

    #[ORM\Column]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private string $title;

    #[ORM\Column]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private string $format;

    #[ORM\Column]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private int $listPrice;

    #[ORM\Column]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private int $amount;

    /**
     * @param int $listPrice the weight the line's revenue was split by: the component's list price at the time of sale
     */
    public function __construct(OrderLine $line, int $position, ?ProductVariant $variant, string $sku, string $title, string $format, int $listPrice, int $amount)
    {
        $this->line = $line;
        $this->position = $position;
        $this->variant = $variant;
        $this->sku = $sku;
        $this->title = $title;
        $this->format = $format;
        $this->listPrice = $listPrice;
        $this->amount = $amount;
    }

    public function getLine(): OrderLine
    {
        return $this->line;
    }

    public function getVariant(): ?ProductVariant
    {
        return $this->variant;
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

    public function getListPrice(): int
    {
        return $this->listPrice;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }
}
