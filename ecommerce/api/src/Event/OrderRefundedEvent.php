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
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\Payment;

/**
 * Dispatched once a refund of some or all of a paid order is committed. The order's state is `refunded` when nothing is left.
 */
final readonly class OrderRefundedEvent
{
    public function __construct(public Order $order, public Payment $payment, public OrderRefund $refund)
    {
    }
}
