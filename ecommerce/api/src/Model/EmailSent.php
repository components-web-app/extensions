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

final readonly class EmailSent
{
    public function __construct(
        #[Groups(['email_sent:read'])]
        public bool $sent,
    ) {
    }
}
