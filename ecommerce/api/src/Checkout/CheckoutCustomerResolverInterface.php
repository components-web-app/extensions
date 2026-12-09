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

use Silverback\EcommerceBundle\Model\CustomerInterface;

/**
 * Decides who places an order at checkout. The default needs a signed-in customer; a site that allows guest checkout
 * can return a customer it creates for the request.
 */
interface CheckoutCustomerResolverInterface
{
    public function resolve(): ?CustomerInterface;
}
