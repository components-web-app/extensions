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

use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Email\OrderMailer;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentAlertEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Each email is sent on its own, so one that fails is logged and does not stop the others.
 */
final readonly class OrderEmailListener
{
    public function __construct(
        private OrderMailer $mailer,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function onOrderPaid(OrderPaidEvent $event): void
    {
        $this->attempt('order confirmation', $event->order->getNumber(), fn () => $this->mailer->sendOrderConfirmation($event->order));
        $this->attempt('new order', $event->order->getNumber(), fn () => $this->mailer->sendNewOrderToAdmins($event->order));
    }

    #[AsEventListener]
    public function onOrderRefunded(OrderRefundedEvent $event): void
    {
        $this->attempt('refund confirmation', $event->order->getNumber(), fn () => $this->mailer->sendRefundConfirmation($event->refund));
    }

    #[AsEventListener]
    public function onPaymentAlert(PaymentAlertEvent $event): void
    {
        $this->attempt('payment alert', $event->payment->getOrder()->getNumber(), fn () => $this->mailer->sendPaymentAlertToAdmins($event->payment, $event->reason));
    }

    private function attempt(string $email, string $order, callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $exception) {
            $this->logger->critical(\sprintf('The %s email could not be sent.', $email), ['order' => $order, 'exception' => $exception]);
        }
    }
}
