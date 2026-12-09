<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Report;

/**
 * The money taken or given back through one payment method in one currency over a period.
 */
final readonly class PaymentReportRow
{
    public const string SALE = 'sale';
    public const string REFUND = 'refund';

    /**
     * @param string $kind   SALE or REFUND
     * @param string $method the payment method's code, or for a payment taken with none (such as an imported one) its gateway
     * @param int    $amount in minor units, positive for refunds too
     */
    public function __construct(
        public string $kind,
        public string $method,
        public string $currency,
        public int $amount,
    ) {
    }
}
