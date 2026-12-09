<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener;

use Silverback\EcommerceBundle\Event\NewsletterPreferenceChangedEvent;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentAlertEvent;
use Silverback\EcommerceBundle\Event\PaymentFailedEvent;
use Silverback\EcommerceBundle\Event\PaymentRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentStartedEvent;
use Silverback\EcommerceBundle\Event\PaymentSucceededEvent;

final class EventRecorder
{
    public const array EVENTS = [OrderPaidEvent::class, OrderCancelledEvent::class, OrderRefundedEvent::class, PaymentAlertEvent::class, PaymentStartedEvent::class, PaymentSucceededEvent::class, PaymentFailedEvent::class, PaymentRefundedEvent::class, NewsletterPreferenceChangedEvent::class];

    /**
     * @var list<array{class: class-string, order: string, detail: ?string}>
     */
    private static array $events = [];

    private static ?NewsletterPreferenceChangedEvent $lastNewsletterEvent = null;

    public static function reset(): void
    {
        self::$events = [];
        self::$lastNewsletterEvent = null;
    }

    public static function lastNewsletterEvent(): ?NewsletterPreferenceChangedEvent
    {
        return self::$lastNewsletterEvent;
    }

    /**
     * @return list<array{class: class-string, order: string, detail: ?string}>
     */
    public static function all(): array
    {
        return self::$events;
    }

    /**
     * @param class-string $class
     *
     * @return list<array{class: class-string, order: string, detail: ?string}>
     */
    public static function of(string $class): array
    {
        return array_values(array_filter(self::$events, static fn (array $event): bool => $event['class'] === $class));
    }

    public function __invoke(object $event): void
    {
        if ($event instanceof NewsletterPreferenceChangedEvent) {
            self::$lastNewsletterEvent = $event;
        }
        self::$events[] = match (true) {
            $event instanceof OrderPaidEvent => ['class' => $event::class, 'order' => $event->order->getNumber(), 'detail' => $event->payment?->getStatus()->value],
            $event instanceof OrderCancelledEvent => ['class' => $event::class, 'order' => $event->order->getNumber(), 'detail' => $event->reason],
            $event instanceof OrderRefundedEvent => ['class' => $event::class, 'order' => $event->order->getNumber(), 'detail' => $event->payment->getStatus()->value],
            $event instanceof PaymentStartedEvent, $event instanceof PaymentSucceededEvent, $event instanceof PaymentFailedEvent, $event instanceof PaymentRefundedEvent => ['class' => $event::class, 'order' => $event->payment->getOrder()->getNumber(), 'detail' => $event->payment->getStatus()->value],
            $event instanceof NewsletterPreferenceChangedEvent => ['class' => $event::class, 'order' => '', 'detail' => \sprintf('%s %s%s %s', $event->change->value, $event->emailAddress, null === $event->previousEmailAddress ? '' : ' from ' . $event->previousEmailAddress, $event->subscribed ? 'subscribed' : 'not subscribed')],
            $event instanceof PaymentAlertEvent => ['class' => $event::class, 'order' => $event->payment->getOrder()->getNumber(), 'detail' => $event->reason],
            default => throw new \LogicException('Unexpected event ' . $event::class),
        };
    }
}
