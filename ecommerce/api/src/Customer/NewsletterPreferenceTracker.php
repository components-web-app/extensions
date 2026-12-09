<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Customer;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Silverback\EcommerceBundle\Event\NewsletterPreferenceChangedEvent;
use Silverback\EcommerceBundle\Model\NewsletterChange;
use Silverback\EcommerceBundle\Model\NewsletterSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Compares each subscriber being saved with how it was loaded, and dispatches NewsletterPreferenceChangedEvent after the flush.
 * suspend() saves changes without announcing them, for imports of data a mailing list already has.
 */
#[AsDoctrineListener(event: Events::postLoad)]
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class NewsletterPreferenceTracker implements ResetInterface
{
    /** @var \WeakMap<NewsletterSubscriberInterface, array{?string, bool}> */
    private \WeakMap $saved;

    /** @var list<array{NewsletterSubscriberInterface, ?NewsletterPreferenceChangedEvent}> */
    private array $flushed = [];

    private bool $suspended = false;

    public function __construct(private readonly EventDispatcherInterface $dispatcher)
    {
        $this->saved = new \WeakMap();
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function suspend(callable $callback): mixed
    {
        $suspended = $this->suspended;
        $this->suspended = true;
        try {
            return $callback();
        } finally {
            $this->suspended = $suspended;
        }
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof NewsletterSubscriberInterface) {
            $this->remember($entity);
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity) {
            if ($entity instanceof NewsletterSubscriberInterface) {
                $this->flushed[] = [$entity, $this->suspended ? null : $this->change($entity)];
            }
        }
    }

    public function postFlush(): void
    {
        $flushed = $this->flushed;
        $this->flushed = [];
        foreach ($flushed as [$customer, $event]) {
            $this->remember($customer);
            if (null !== $event) {
                $this->dispatcher->dispatch($event);
            }
        }
    }

    public function reset(): void
    {
        $this->saved = new \WeakMap();
        $this->flushed = [];
        $this->suspended = false;
    }

    private function change(NewsletterSubscriberInterface $customer): ?NewsletterPreferenceChangedEvent
    {
        [$previousEmail, $wasSubscribed] = $this->saved[$customer] ?? [null, false];
        $email = (string) $customer->getEmailAddress();
        $subscribed = $customer->isSubscribedToNewsletter();
        $emailChanged = null !== $previousEmail && $previousEmail !== $email;
        $change = match (true) {
            $subscribed && !$wasSubscribed => NewsletterChange::Subscribed,
            !$subscribed && $wasSubscribed => NewsletterChange::Unsubscribed,
            $subscribed && $emailChanged => NewsletterChange::EmailChanged,
            default => null,
        };
        if (null === $change || '' === $email) {
            return null;
        }

        return new NewsletterPreferenceChangedEvent($customer, $change, $email, $emailChanged ? $previousEmail : null, $subscribed, $wasSubscribed);
    }

    private function remember(NewsletterSubscriberInterface $customer): void
    {
        $this->saved[$customer] = [$customer->getEmailAddress(), $customer->isSubscribedToNewsletter()];
    }
}
