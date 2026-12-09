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

enum OrderState: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public const string WORKFLOW = 'ecommerce_order';
    public const string PAY = 'pay';
    public const string CANCEL = 'cancel';
    public const string REFUND = 'refund';

    /**
     * @return list<self>
     */
    public static function holdingCouponUses(): array
    {
        return [self::AwaitingPayment, self::Paid, self::Refunded];
    }
}
