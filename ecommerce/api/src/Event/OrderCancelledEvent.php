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

use Silverback\EcommerceBundle\Entity\Order;

/**
 * Dispatched once an unpaid order's cancellation is committed, which releases its coupon reservation.
 */
final readonly class OrderCancelledEvent
{
    public const string BASKET_CHANGED = 'basket_changed';
    public const string REPLACED = 'replaced';
    public const string EXPIRED = 'expired';

    public function __construct(public Order $order, public string $reason)
    {
    }
}
