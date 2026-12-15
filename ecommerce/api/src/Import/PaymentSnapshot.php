<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Import;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;

/**
 * The payment that settled an imported order, taken through another system. Its amount and currency are the order's,
 * and it is succeeded, or refunded with the order.
 */
final readonly class PaymentSnapshot
{
    /**
     * @param string                  $gateway     the system the payment was taken through, such as "sylius"; never the configured gateway
     * @param \DateTimeImmutable|null $completedAt defaults to the order's paidAt
     * @param string|null             $methodCode  the method it was taken with, which the payment report groups by; without one, the gateway
     * @param string|null             $methodName  shown as its label when there is no card
     */
    public function __construct(
        public string $gateway,
        public \DateTimeImmutable $requestedAt,
        public ?\DateTimeImmutable $completedAt = null,
        public ?string $transactionId = null,
        public ?string $statusDetail = null,
        public ?string $cardType = null,
        public ?string $lastFourDigits = null,
        public PaymentMethodKind $kind = PaymentMethodKind::Card,
        public ?string $methodCode = null,
        public ?string $methodName = null,
    ) {
        if ('' === $gateway || mb_strlen($gateway) > 32) {
            throw new \InvalidArgumentException('A payment gateway name has 1 to 32 characters.');
        }
        if (null !== $methodCode && ('' === $methodCode || mb_strlen($methodCode) > 64)) {
            throw new \InvalidArgumentException('A payment method code has 1 to 64 characters.');
        }
    }
}
