<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment\Offline;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\ManuallySettledGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;
use Silverback\EcommerceBundle\Payment\Offline\OfflineGatewayFactory;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;

class OfflineGatewayTest extends TestCase
{
    public function testTheFactoryTakesOfflinePaymentsWithNoSettings(): void
    {
        $factory = new OfflineGatewayFactory();

        self::assertSame(['offline', 'Offline / bank transfer', [], [PaymentMethodKind::Offline]], [$factory->getName(), $factory->getLabel(), $factory->getConfigFields(), $factory->getSupportedKinds()]);
    }

    public function testAStartWaitsForTheCustomerAndIsSettledByHand(): void
    {
        $gateway = (new OfflineGatewayFactory())->create(new GatewayConfig());
        $result = $gateway->start(PaymentFixtures::payment(PaymentFixtures::method('bank', 'offline', PaymentMethodKind::Offline)), PaymentFixtures::method('bank', 'offline', PaymentMethodKind::Offline), [], new StartContext('https://api.example.com/return', null));

        self::assertInstanceOf(ManuallySettledGatewayInterface::class, $gateway);
        self::assertSame([GatewayOutcome::ActionRequired, null, false], [$result->outcome, $result->action, $result->isOutcomeUnknown()]);
    }
}
