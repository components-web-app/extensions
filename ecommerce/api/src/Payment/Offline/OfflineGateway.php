<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Offline;

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\ManuallySettledGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;

final readonly class OfflineGateway implements ManuallySettledGatewayInterface
{
    public function start(Payment $payment, PaymentMethod $method, array $payload, StartContext $context): GatewayResult
    {
        return GatewayResult::awaitingCustomer(null);
    }
}
