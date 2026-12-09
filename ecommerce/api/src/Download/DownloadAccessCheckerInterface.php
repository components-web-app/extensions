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

use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Model\CustomerInterface;

/**
 * Asked before a download link is issued to the entitlement's own customer, for example to require a verified email
 * address outside the session the order was placed in.
 */
interface DownloadAccessCheckerInterface
{
    /**
     * @return string|null null to allow the link, or the reason it is refused, which is shown to the customer
     */
    public function check(DownloadEntitlement $entitlement, CustomerInterface $customer): ?string;
}
