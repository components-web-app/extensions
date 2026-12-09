<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Checkout;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Order\OrderTransaction;
use Silverback\EcommerceBundle\Payment\PaymentFinaliser;

/**
 * Once a basket changes, its unpaid order no longer matches it and is cancelled. An order with a payment in flight is
 * kept until that payment settles, and cancelled then if the payment does not succeed.
 */
final readonly class BasketChangeHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderTransaction $transaction,
        private PaymentFinaliser $finaliser,
    ) {
    }

    public function basketChanged(Basket $basket): void
    {
        if (null === $basket->getId()) {
            return;
        }

        /** @var list<Order> $orders */
        $orders = $this->entityManager->getRepository(Order::class)->findBy(['basket' => $basket, 'state' => OrderState::AwaitingPayment]);
        foreach ($orders as $order) {
            $this->transaction->run(function () use ($order): void {
                $this->transaction->lock($order);
                if (OrderState::AwaitingPayment !== $order->getState()) {
                    return;
                }
                if ($this->finaliser->hasPaymentInFlight($order)) {
                    $order->markBasketChanged();

                    return;
                }
                $this->finaliser->cancel($order, OrderCancelledEvent::BASKET_CHANGED);
            });
        }
    }
}
