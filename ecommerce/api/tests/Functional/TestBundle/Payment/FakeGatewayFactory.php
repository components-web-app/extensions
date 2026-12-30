<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment;

use Doctrine\DBAL\Connection;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\ApplePayDomainAssociation;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayFactoryInterface;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentGatewayInterface;

final readonly class FakeGatewayFactory implements GatewayFactoryInterface
{
    public const string NAME = 'fake';

    public function __construct(private ?Connection $connection = null)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getLabel(): string
    {
        return 'Fake';
    }

    public function getConfigFields(): array
    {
        return [
            new GatewayConfigField('apiKey', required: true, secret: true, label: 'API key'),
            new GatewayConfigField('webhookSecret', secret: true),
            new GatewayConfigField('publicKey', public: true),
            new GatewayConfigField('sandbox', GatewayConfigField::BOOL, public: true),
            new GatewayConfigField('merchantId'),
            new GatewayConfigField('retries', GatewayConfigField::INT),
            new GatewayConfigField(ApplePayDomainAssociation::SETTING, GatewayConfigField::TEXT, kinds: [PaymentMethodKind::ApplePay]),
        ];
    }

    public function getSupportedKinds(): array
    {
        return [PaymentMethodKind::Card, PaymentMethodKind::PayPal, PaymentMethodKind::ApplePay];
    }

    public function create(GatewayConfig $config): PaymentGatewayInterface
    {
        return new FakeGateway($config->secret('apiKey') ?? throw new \LogicException('The fake method has no API key.'), $config->string('publicKey'), $this->connection);
    }
}
