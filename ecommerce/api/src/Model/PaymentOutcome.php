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

use Symfony\Component\Serializer\Attribute\Groups;

final readonly class PaymentOutcome
{
    /**
     * @param \ArrayObject<string, mixed>|null $action
     */
    public function __construct(
        #[Groups(['payment_outcome:read'])]
        public string $paymentId,
        #[Groups(['payment_outcome:read'])]
        public string $status,
        #[Groups(['payment_outcome:read'])]
        public ?string $statusDetail = null,
        #[Groups(['payment_outcome:read'])]
        public ?\ArrayObject $action = null,
    ) {
    }
}
