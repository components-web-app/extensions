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

use Silverback\EcommerceBundle\Entity\Payment;

interface RefundingGatewayInterface extends PaymentGatewayInterface
{
    public function refund(Payment $payment, int $amount): GatewayResult;
}
