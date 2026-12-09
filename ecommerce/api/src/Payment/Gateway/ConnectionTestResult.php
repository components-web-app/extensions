<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

use Symfony\Component\Serializer\Attribute\Groups;

final readonly class ConnectionTestResult
{
    public function __construct(
        #[Groups(['connection_test:read'])]
        public bool $ok,
        #[Groups(['connection_test:read'])]
        public string $message,
    ) {
    }
}
