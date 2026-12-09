<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Payment;

use ApiPlatform\Test\Client;

trait OpayoWalletTrait
{
    protected const string GOOGLE_GATEWAY_MERCHANT_ID = '01234567890123456789';
    protected const string DOMAIN_ASSOCIATION = "7B227073704964223A2246353042434445463641424131333244313337423841323646433341334143\n";

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    protected static function createApplePayMethod(Client $client, array $config = [], array $extra = []): array
    {
        return self::postAsAdmin($client, '/payment_methods', $extra + [
            'code' => 'apple_pay',
            'name' => 'Apple Pay',
            'gatewayFactory' => 'opayo',
            'kind' => 'apple_pay',
            'gatewayConfig' => $config + self::opayoCredentials(),
        ]);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    protected static function createGooglePayMethod(Client $client, array $config = []): array
    {
        return self::postAsAdmin($client, '/payment_methods', [
            'code' => 'google_pay',
            'name' => 'Google Pay',
            'gatewayFactory' => 'opayo',
            'kind' => 'google_pay',
            'gatewayConfig' => $config + ['googlePayGatewayMerchantId' => self::GOOGLE_GATEWAY_MERCHANT_ID] + self::opayoCredentials(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function opayoCredentials(): array
    {
        return ['vendorName' => 'testvendor', 'integrationKey' => 'test-integration-key', 'integrationPassword' => 'test-integration-password', 'sandbox' => true];
    }
}
