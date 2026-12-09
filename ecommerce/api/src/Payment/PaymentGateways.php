<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;

final readonly class PaymentGateways
{
    public function __construct(
        private GatewayRegistry $registry,
        private PaymentMethodConfigurator $configurator,
        private PaymentMethods $methods,
    ) {
    }

    public function forMethod(PaymentMethod $method): PaymentGatewayInterface
    {
        return $this->registry->get($method->getGatewayFactory())->create($this->configurator->open($method));
    }

    public function forPayment(Payment $payment): ?PaymentGatewayInterface
    {
        $method = $this->methods->of($payment);
        if (null === $method || $method->getGatewayFactory() !== $payment->getGateway() || !$this->registry->has($payment->getGateway())) {
            return null;
        }

        return $this->forMethod($method);
    }

    public function isInstalled(string $gateway): bool
    {
        return $this->registry->has($gateway);
    }
}
