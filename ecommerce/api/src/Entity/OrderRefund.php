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
use Silverback\EcommerceBundle\Exception\RefundNotPossibleException;
use Silverback\EcommerceBundle\Serializer\AdminOrderContextBuilder;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Money given back for some or all of an order's lines, never changed once made. An order's refunds are numbered from 1.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order_refund')]
#[ORM\UniqueConstraint(name: 'ecommerce_order_refund_number', columns: ['order_id', 'number'])]
class OrderRefund
{
    use IdTrait;

    #[ORM\ManyToOne(inversedBy: 'refunds')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $number;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $amount = 0;

    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['order:read'])]
    private int $postage = 0;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $reason;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $note;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private bool $removeDownloads;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $transactionId = null;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $refundedAt;

    /**
     * Made by an admin at the payment provider and only recorded here, so no provider refund belongs to it.
     */
    #[ORM\Column(options: ['default' => false])]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private bool $recordedOnly = false;

    /**
     * Who recorded it, for a refund recorded only.
     */
    #[ORM\Column(length: 180, nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $recordedBy = null;

    /**
     * @var Collection<int, OrderRefundLine>
     */
    #[ORM\OneToMany(targetEntity: OrderRefundLine::class, mappedBy: 'refund', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['order:read'])]
    private Collection $lines;

    /**
     * @param array<int, int>|null $amounts minor units by order line position, or null for everything left, postage included
     * @param int|null             $postage minor units of postage, or null for what is left of it when $amounts is null and none otherwise
     *
     * @throws RefundNotPossibleException
     */
    public function __construct(Order $order, ?array $amounts, \DateTimeImmutable $refundedAt, ?string $reason = null, ?string $note = null, bool $removeDownloads = true, ?int $postage = null)
    {
        $this->order = $order;
        $this->number = $order->getRefunds()->count() + 1;
        $this->refundedAt = $refundedAt;
        $this->reason = $reason;
        $this->note = $note;
        $this->removeDownloads = $removeDownloads;
        $this->lines = new ArrayCollection();
        foreach ($order->getLines() as $line) {
            $left = $line->getTotal() - $line->getRefundedAmount();
            if (null === $amounts) {
                $amount = $line->isReturned() ? null : $left;
            } else {
                $amount = $amounts[$line->getPosition()] ?? null;
                unset($amounts[$line->getPosition()]);
            }
            if (null === $amount) {
                continue;
            }
            if ($line->isReturned() || $amount > $left) {
                throw new RefundNotPossibleException(\sprintf('There is less than that left to refund on %s.', $line->getTitle()));
            }
            if ($amount < 0 || (0 === $amount && $left > 0)) {
                throw new RefundNotPossibleException(\sprintf('Enter an amount to refund on %s.', $line->getTitle()));
            }
            $this->lines->add(new OrderRefundLine($this, $line, $amount, $amount === $left ? $line->getQuantity() : 0));
            $this->amount += $amount;
        }
        if (null !== $amounts && [] !== $amounts) {
            throw new RefundNotPossibleException('One of the products is not in this order.');
        }
        $postageLeft = $order->getPostage() - $order->getRefundedPostage();
        $postage ??= null === $amounts ? $postageLeft : 0;
        if ($postage < 0 || $postage > $postageLeft) {
            throw new RefundNotPossibleException('There is less than that left to refund on postage.');
        }
        $this->postage = $postage;
        $this->amount += $postage;
        if ($this->lines->isEmpty() && 0 === $postage) {
            throw new RefundNotPossibleException('Choose at least one product to refund.');
        }
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getReceiptNumber(): string
    {
        return $this->order->getNumber() . '-R' . $this->number;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPostage(): int
    {
        return $this->postage;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function isRemoveDownloads(): bool
    {
        return $this->removeDownloads;
    }

    public function getTransactionId(): ?string
    {
        return $this->transactionId;
    }

    public function setTransactionId(?string $transactionId): void
    {
        $this->transactionId = $transactionId;
    }

    public function isRecordedOnly(): bool
    {
        return $this->recordedOnly;
    }

    public function getRecordedBy(): ?string
    {
        return $this->recordedBy;
    }

    public function markRecordedOnly(?string $recordedBy): void
    {
        $this->recordedOnly = true;
        $this->recordedBy = $recordedBy;
        $this->transactionId = null;
    }

    public function getRefundedAt(): \DateTimeImmutable
    {
        return $this->refundedAt;
    }

    /**
     * @return Collection<int, OrderRefundLine>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }
}
