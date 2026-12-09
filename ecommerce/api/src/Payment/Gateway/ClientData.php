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

final readonly class ClientData
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(public array $data = [])
    {
    }
}
