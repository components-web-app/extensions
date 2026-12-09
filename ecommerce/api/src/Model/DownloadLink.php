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

final readonly class DownloadLink
{
    public function __construct(
        #[Groups(['download_link:read'])]
        public string $url,
        #[Groups(['download_link:read'])]
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
