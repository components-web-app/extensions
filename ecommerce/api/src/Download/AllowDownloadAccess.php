<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Download;

use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;

final readonly class AllowDownloadAccess implements DownloadAccessCheckerInterface
{
    public function check(DownloadEntitlement $entitlement, Customer $customer): ?string
    {
        return null;
    }
}
