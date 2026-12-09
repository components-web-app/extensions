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
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Secret\Secret;

class GatewayConfigTest extends TestCase
{
    public function testItReadsEachType(): void
    {
        $config = new GatewayConfig(['vendor' => 'shop', 'sandbox' => true, 'retries' => 3, 'apiKey' => new Secret('k-123')]);

        self::assertSame(['shop', true, 3, 'k-123'], [$config->string('vendor'), $config->bool('sandbox'), $config->int('retries'), $config->secret('apiKey')?->reveal()]);
    }

    public function testAMissingOrMistypedValueIsNullOrFalse(): void
    {
        $config = new GatewayConfig(['vendor' => 3, 'sandbox' => 'yes', 'apiKey' => 'plain']);

        self::assertSame([null, false, null, null, null], [$config->string('vendor'), $config->bool('sandbox'), $config->int('retries'), $config->secret('apiKey'), $config->string('missing')]);
    }

    public function testItNeverShowsASecretWhenDumped(): void
    {
        $config = new GatewayConfig(['apiKey' => new Secret('k-123')]);

        self::assertStringNotContainsString('k-123', print_r($config, true));
        self::assertStringNotContainsString('k-123', var_export($config, true));
        self::assertStringNotContainsString('k-123', (string) json_encode($config));
    }
}
