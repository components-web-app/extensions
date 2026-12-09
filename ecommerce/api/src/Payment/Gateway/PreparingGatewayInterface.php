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

use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\PaymentMethod;

interface PreparingGatewayInterface extends PaymentGatewayInterface
{
    public function prepare(Order $order, PaymentMethod $method, PrepareContext $context): ?ClientData;
}
