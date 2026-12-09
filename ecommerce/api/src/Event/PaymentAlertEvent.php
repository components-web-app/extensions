<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Event;

use Silverback\EcommerceBundle\Entity\Payment;

/**
 * Something about a payment needs a person to look at it. The site decides how admins are told.
 */
final readonly class PaymentAlertEvent
{
    public const string AMOUNT_MISMATCH = 'amount_mismatch';
    public const string LATE_SUCCESS_REFUNDED = 'late_success_refunded';
    public const string LATE_SUCCESS_NOT_REFUNDED = 'late_success_not_refunded';
    /** A payment was abandoned before the gateway gave any answer about it, so the card may have been charged. */
    public const string OUTCOME_UNKNOWN_ABANDONED = 'outcome_unknown_abandoned';

    public function __construct(public Payment $payment, public string $reason)
    {
    }
}
