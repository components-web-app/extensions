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
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Runs before the order emails, which link to the downloads. A failure is logged so the emails are still sent.
 */
final readonly class DownloadEntitlementListener
{
    public const int PRIORITY = 100;

    public function __construct(
        private DownloadEntitlements $entitlements,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(priority: self::PRIORITY)]
    public function onOrderPaid(OrderPaidEvent $event): void
    {
        try {
            $this->entitlements->grant($event->order);
        } catch (\Throwable $exception) {
            $this->logger->critical('The downloads for a paid order could not be granted.', ['order' => $event->order->getNumber(), 'exception' => $exception]);
        }
    }

    #[AsEventListener(priority: self::PRIORITY)]
    public function onOrderRefunded(OrderRefundedEvent $event): void
    {
        try {
            $this->entitlements->revokeRefunded($event->refund);
        } catch (\Throwable $exception) {
            $this->logger->critical('The downloads for a refunded order could not be revoked: revoke them by hand.', ['order' => $event->order->getNumber(), 'exception' => $exception]);
        }
    }
}
