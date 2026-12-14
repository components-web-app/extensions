<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class RefundInput
{
    /**
     * @var array<array-key, mixed>|null `{position, amount}` for each order line to refund, or null for everything left
     */
    #[Assert\All([new Assert\Collection([
        'position' => [new Assert\NotNull(), new Assert\Type('int'), new Assert\PositiveOrZero()],
        'amount' => [new Assert\NotNull(), new Assert\Type('int'), new Assert\PositiveOrZero()],
    ])])]
    #[Assert\Unique(fields: ['position'])]
    public ?array $lines = null;

    /**
     * Postage to refund, in minor units: by default what is left of it when `lines` is null, and none otherwise.
     */
    #[Assert\PositiveOrZero]
    public ?int $postage = null;

    /**
     * Shown to the customer on the refund's email and receipt.
     */
    #[Assert\Length(max: 255)]
    public ?string $reason = null;

    /**
     * Only admins see it.
     */
    #[Assert\Length(max: 2000)]
    public ?string $note = null;

    public bool $removeDownloads = true;

    /**
     * The order's refunded total the admin was looking at: another refund since then stops this one.
     */
    public ?int $refundedTotal = null;

    /**
     * Records a refund the admin made at the payment provider themselves, without asking the provider to make it.
     */
    public bool $recordOnly = false;

    #[Assert\Callback]
    public function validateRecordOnly(ExecutionContextInterface $context): void
    {
        if (!$this->recordOnly) {
            return;
        }
        if ('' === trim((string) $this->reason)) {
            $context->buildViolation('Give a reason for a refund recorded on the website only.')->atPath('reason')->addViolation();
        }
        if (null === $this->refundedTotal) {
            $context->buildViolation('Send the refunded total you were looking at.')->atPath('refundedTotal')->addViolation();
        }
    }

    /**
     * @return array<int, int>|null
     */
    public function amounts(): ?array
    {
        return null === $this->lines ? null : array_column($this->lines, 'amount', 'position');
    }
}
