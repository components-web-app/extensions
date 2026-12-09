<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

/**
 * A site's user with a newsletter choice. Changes to it, or to a subscriber's email address, dispatch NewsletterPreferenceChangedEvent.
 * A CWA user already has getEmailAddress().
 */
interface NewsletterSubscriberInterface
{
    public function getEmailAddress(): ?string;

    public function isSubscribedToNewsletter(): bool;
}
