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
use Silverback\EcommerceBundle\Entity\Payment;

/**
 * Dispatched once an order's payment is committed. Listeners send emails, grant downloads and so on; one that fails is
 * logged and does not undo the payment. A free order has no payment.
 */
final readonly class OrderPaidEvent
{
    public function __construct(public Order $order, public ?Payment $payment)
    {
    }
}
