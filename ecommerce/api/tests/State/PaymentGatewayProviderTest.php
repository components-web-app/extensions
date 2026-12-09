<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\State;

use ApiPlatform\Metadata\GetCollection;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\State\PaymentGatewayProvider;
use Silverback\EcommerceBundle\Tests\Payment\Gateway\StubGatewayFactory;

class PaymentGatewayProviderTest extends TestCase
{
    public function testItListsEachInstalledGatewayByNameWithItsKindsAndSettings(): void
    {
        $registry = new GatewayRegistry([
            new StubGatewayFactory('zebra', [new GatewayConfigField('apiKey', required: true, secret: true, label: 'API key'), new GatewayConfigField('live', GatewayConfigField::BOOL, public: true, kinds: [PaymentMethodKind::ApplePay])], [PaymentMethodKind::Card, PaymentMethodKind::ApplePay]),
            new StubGatewayFactory('alpha', [], [PaymentMethodKind::Offline]),
        ]);

        $gateways = (new PaymentGatewayProvider($registry))->provide(new GetCollection());

        self::assertSame(
            [
                ['alpha', 'Alpha', ['offline'], []],
                ['zebra', 'Zebra', ['card', 'apple_pay'], [
                    ['name' => 'apiKey', 'label' => 'API key', 'type' => 'string', 'required' => true, 'secret' => true, 'public' => false, 'kinds' => []],
                    ['name' => 'live', 'label' => 'live', 'type' => 'bool', 'required' => false, 'secret' => false, 'public' => true, 'kinds' => ['apple_pay']],
                ]],
            ],
            array_map(static fn ($gateway): array => [$gateway->name, $gateway->label, $gateway->kinds, $gateway->configFields], $gateways),
        );
    }
}
