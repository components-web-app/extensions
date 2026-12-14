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

use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\ReviewRequestState;

/**
 * A settled order from another shop, as it was sold. OrderImporter turns it into an Order.
 */
final readonly class OrderSnapshot
{
    /**
     * @param list<OrderLineSnapshot> $lines
     * @param OrderState              $state      paid or refunded
     * @param string|null             $email      defaults to the customer's
     * @param string|null             $couponCode defaults to the coupon's code
     * @param Coupon|null             $coupon     the site's coupon, when it has one, so the order counts as one of its uses
     * @param int                     $postage    charged on top of the lines, in minor units
     */
    public function __construct(
        public string $number,
        public Customer $customer,
        public string $currency,
        public BillingAddress $billingAddress,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $paidAt,
        public array $lines,
        public ?PaymentSnapshot $payment = null,
        public OrderState $state = OrderState::Paid,
        public ?\DateTimeImmutable $refundedAt = null,
        public ?string $email = null,
        public ?string $couponCode = null,
        public ?Coupon $coupon = null,
        public ReviewRequestState $reviewRequest = ReviewRequestState::Skipped,
        public int $postage = 0,
    ) {
        if ($postage < 0) {
            throw new \InvalidArgumentException('Postage cannot be negative.');
        }
        if ('' === $number || mb_strlen($number) > 32) {
            throw new \InvalidArgumentException('An order number has 1 to 32 characters.');
        }
        if (1 !== preg_match('/\A[A-Z]{3}\z/', $currency)) {
            throw new \InvalidArgumentException('The currency is a three-letter ISO 4217 code, such as GBP.');
        }
        if ([] === $lines || !array_is_list($lines) || [] !== array_filter($lines, static fn (mixed $line): bool => !$line instanceof OrderLineSnapshot)) {
            throw new \InvalidArgumentException(\sprintf('An order needs a list of at least one %s.', OrderLineSnapshot::class));
        }
        if (!\in_array($state, [OrderState::Paid, OrderState::Refunded], true)) {
            throw new \InvalidArgumentException('Only a paid or refunded order can be imported.');
        }
        if ((OrderState::Refunded === $state) !== (null !== $refundedAt)) {
            throw new \InvalidArgumentException('A refunded order needs refundedAt, and a paid one cannot have it.');
        }
    }
}
