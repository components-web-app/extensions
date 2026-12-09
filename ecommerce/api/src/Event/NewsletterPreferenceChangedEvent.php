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

use Silverback\EcommerceBundle\Model\NewsletterChange;
use Silverback\EcommerceBundle\Model\NewsletterSubscriberInterface;

/**
 * Dispatched once a customer's newsletter choice or a subscriber's email address is saved, for a mailing list to follow.
 * The previous email address is set when the address changed in the same save; a list keyed by email removes that one.
 */
final readonly class NewsletterPreferenceChangedEvent
{
    public function __construct(
        public NewsletterSubscriberInterface $customer,
        public NewsletterChange $change,
        public string $emailAddress,
        public ?string $previousEmailAddress,
        public bool $subscribed,
        public bool $wasSubscribed,
    ) {
    }
}
