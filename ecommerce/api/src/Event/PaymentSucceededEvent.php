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

use Silverback\EcommerceBundle\Entity\Payment;

final readonly class PaymentSucceededEvent
{
    public function __construct(public Payment $payment)
    {
    }
}
