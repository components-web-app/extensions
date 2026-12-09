<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Checkout;

use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Model\CustomerInterface;

final readonly class SignedInCustomerResolver implements CheckoutCustomerResolverInterface
{
    public function __construct(private CurrentCustomer $currentCustomer)
    {
    }

    public function resolve(): ?CustomerInterface
    {
        return $this->currentCustomer->get();
    }
}
