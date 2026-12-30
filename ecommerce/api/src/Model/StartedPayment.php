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

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;

final readonly class StartedPayment
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public Payment $payment,
        public PaymentMethod $method,
        public array $payload,
        public ?BrowserData $browser,
        public ?string $clientIp,
    ) {
    }
}
