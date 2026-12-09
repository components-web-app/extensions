<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Entity;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;

class PaymentMethodTest extends TestCase
{
    public function testANewMethodIsEnabledFirstInLineAndHasNoSettings(): void
    {
        $method = new PaymentMethod();

        self::assertSame([true, 0, [], [], null, null, false], [$method->isEnabled(), $method->getPosition(), $method->getStoredConfig(), $method->getSealedSecrets(), $method->getPendingConfig(), $method->getKind(), $method->isFactoryChanged()]);
    }

    public function testChangingTheGatewayIsNoticedUntilTheSettingsAreStored(): void
    {
        $method = PaymentFixtures::method();
        $method->storeConfig([], []);
        $method->setGatewayFactory('stub');
        self::assertFalse($method->isFactoryChanged());

        $method->setGatewayFactory('other');
        $method->setGatewayConfig(['a' => 'b']);
        self::assertSame([true, ['a' => 'b']], [$method->isFactoryChanged(), $method->getPendingConfig()]);

        $method->storeConfig(['a' => 'b'], ['s' => 'v1:x']);
        self::assertSame([false, null, ['a' => 'b'], ['s' => 'v1:x']], [$method->isFactoryChanged(), $method->getPendingConfig(), $method->getStoredConfig(), $method->getSealedSecrets()]);
    }
}
