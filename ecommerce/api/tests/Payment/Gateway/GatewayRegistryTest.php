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

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\UnknownGatewayException;

class GatewayRegistryTest extends TestCase
{
    public function testItFindsEachFactoryByNameInTheOrderGiven(): void
    {
        $first = new StubGatewayFactory('first');
        $second = new StubGatewayFactory('second');
        $registry = new GatewayRegistry([$first, $second]);

        self::assertSame([$first, $second], $registry->all());
        self::assertSame($second, $registry->get('second'));
        self::assertTrue($registry->has('first'));
        self::assertFalse($registry->has('third'));
    }

    public function testAnUnknownNameThrows(): void
    {
        $this->expectException(UnknownGatewayException::class);
        $this->expectExceptionMessage('No payment gateway named "third" is installed.');

        (new GatewayRegistry([new StubGatewayFactory('first')]))->get('third');
    }

    public function testTwoFactoriesWithOneNameAreRefused(): void
    {
        $this->expectException(\LogicException::class);

        new GatewayRegistry([new StubGatewayFactory('same'), new StubGatewayFactory('same')]);
    }
}
