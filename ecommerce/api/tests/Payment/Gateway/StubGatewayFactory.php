<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment\Gateway;

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayFactoryInterface;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;

final class StubGatewayFactory implements GatewayFactoryInterface
{
    public ?GatewayConfig $built = null;

    /**
     * @param list<GatewayConfigField> $fields
     * @param list<PaymentMethodKind>  $kinds
     */
    public function __construct(private readonly string $name = 'stub', private readonly array $fields = [], private readonly array $kinds = [PaymentMethodKind::Card])
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return ucfirst($this->name);
    }

    public function getConfigFields(): array
    {
        return $this->fields;
    }

    public function getSupportedKinds(): array
    {
        return $this->kinds;
    }

    public function create(GatewayConfig $config): PaymentGatewayInterface
    {
        $this->built = $config;

        return new class implements PaymentGatewayInterface {
            public function start(Payment $payment, PaymentMethod $method, array $payload, StartContext $context): GatewayResult
            {
                return GatewayResult::pending();
            }
        };
    }
}
