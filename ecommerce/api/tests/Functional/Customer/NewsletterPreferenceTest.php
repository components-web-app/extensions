<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Customer;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Customer\NewsletterPreferenceTracker;
use Silverback\EcommerceBundle\Event\NewsletterPreferenceChangedEvent;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;

class NewsletterPreferenceTest extends FunctionalTestCase
{
    public function test_subscribing_and_unsubscribing_are_announced_once_saved(): void
    {
        $user = $this->reader();

        $user->setSubscribedToNewsletter(true);
        self::assertSame([], $this->changes(), 'nothing is announced before the change is saved');
        $this->manager()->flush();
        $user->setSubscribedToNewsletter(false);
        $this->manager()->flush();

        self::assertSame(['subscribed reader@example.com subscribed', 'unsubscribed reader@example.com not subscribed'], $this->changes());
    }

    public function test_a_new_email_address_is_announced_with_the_old_one(): void
    {
        $user = $this->reader(subscribed: true);

        $user->setEmailAddress('ada@example.com');
        $this->manager()->flush();

        self::assertSame(['email_changed ada@example.com from reader@example.com subscribed'], $this->changes());
        $event = $this->lastEvent();
        self::assertTrue($event->wasSubscribed);
    }

    public function test_unsubscribing_while_changing_the_email_names_the_old_address(): void
    {
        $user = $this->reader(subscribed: true);

        $user->setEmailAddress('ada@example.com');
        $user->setSubscribedToNewsletter(false);
        $this->manager()->flush();

        self::assertSame(['unsubscribed ada@example.com from reader@example.com not subscribed'], $this->changes());
    }

    public function test_a_new_subscribed_customer_is_announced_and_an_unsubscribed_one_is_not(): void
    {
        $this->manager()->persist(new User('joiner', 'joiner', subscribedToNewsletter: true));
        $this->manager()->persist(new User('quiet', 'quiet'));
        $this->manager()->flush();

        self::assertSame(['subscribed joiner@example.com subscribed'], $this->changes());
    }

    public function test_other_changes_announce_nothing_and_a_customer_loaded_again_is_compared_with_what_was_saved(): void
    {
        $user = $this->reader(subscribed: true);
        $id = $user->getId();
        $this->manager()->clear();

        $loaded = $this->manager()->find(User::class, $id);
        \assert($loaded instanceof User);
        $this->manager()->flush();
        $loaded->setSubscribedToNewsletter(true);
        $this->manager()->flush();

        self::assertSame([], $this->changes());
    }

    public function test_changes_made_while_suspended_are_not_announced(): void
    {
        $user = $this->reader();
        $tracker = self::getContainer()->get(NewsletterPreferenceTracker::class);
        \assert($tracker instanceof NewsletterPreferenceTracker);

        $tracker->suspend(function () use ($user): void {
            $user->setSubscribedToNewsletter(true);
            $this->manager()->flush();
        });
        $user->setSubscribedToNewsletter(true);
        $this->manager()->flush();

        self::assertSame([], $this->changes());
    }

    private function reader(bool $subscribed = false): User
    {
        $user = new User('reader', 'reader', subscribedToNewsletter: $subscribed);
        $this->manager()->persist($user);
        $this->manager()->flush();
        EventRecorder::reset();

        return $user;
    }

    /**
     * @return list<string>
     */
    private function changes(): array
    {
        return array_map(static fn (array $event): string => (string) $event['detail'], EventRecorder::of(NewsletterPreferenceChangedEvent::class));
    }

    private function lastEvent(): NewsletterPreferenceChangedEvent
    {
        $event = EventRecorder::lastNewsletterEvent();
        self::assertNotNull($event);

        return $event;
    }

    private function manager(): EntityManagerInterface
    {
        if (!static::$booted) {
            static::bootKernel();
        }
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
