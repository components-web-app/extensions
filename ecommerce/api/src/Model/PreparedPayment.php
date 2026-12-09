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

final readonly class PreparedPayment
{
    /**
     * @param \ArrayObject<string, mixed> $clientData
     */
    public function __construct(
        #[Groups(['prepared_payment:read'])]
        public string $method,
        #[Groups(['prepared_payment:read'])]
        public \ArrayObject $clientData,
    ) {
    }
}
