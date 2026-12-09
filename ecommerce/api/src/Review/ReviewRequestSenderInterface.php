<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Review;

use Silverback\EcommerceBundle\Entity\Order;

/**
 * Asks a customer to review what they bought. The default emails them through the mailer; a site can alias this
 * interface to a mailing service instead.
 */
interface ReviewRequestSenderInterface
{
    /**
     * When false, ecommerce:orders:request-reviews sends nothing and leaves every order waiting.
     */
    public function isEnabled(): bool;

    /**
     * @return bool false when the order has nothing to review, so it is skipped and never asked
     *
     * @throws \Throwable when the request could not be sent; the order is tried again on the next run
     */
    public function send(Order $order): bool;
}
