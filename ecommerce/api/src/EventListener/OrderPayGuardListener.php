<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\EventListener;

use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * An order is paid only by a succeeded payment of exactly its total, or when it costs nothing.
 */
#[AsEventListener('workflow.ecommerce_order.guard.pay')]
final readonly class OrderPayGuardListener
{
    public function __invoke(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            $event->setBlocked(true, 'Not an order.');

            return;
        }
        if (0 === $order->getTotal()) {
            return;
        }
        foreach ($order->getPayments() as $payment) {
            if ($order->isPaidBy($payment)) {
                return;
            }
        }
        $event->setBlocked(true, 'The order has no succeeded payment for its total.');
    }
}
