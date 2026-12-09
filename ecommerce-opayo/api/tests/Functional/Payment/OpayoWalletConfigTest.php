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
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;

class OpayoWalletConfigTest extends FunctionalTestCase
{
    use OpayoWalletTrait;

    public function testGooglePayPublicConfigHoldsOnlyWhatTheGooglePayButtonNeeds(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);

        $publicConfig = self::publicConfigs($client)['google_pay'];

        self::assertSame(['gatewayMerchantId' => self::GOOGLE_GATEWAY_MERCHANT_ID, 'environment' => 'TEST', 'merchantId' => null], $publicConfig);
    }

    public function testGooglePayIsInProductionForALiveMethodWithGooglesMerchantId(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client, ['sandbox' => false, 'googlePayMerchantId' => 'BCR2DN4T000000']);

        self::assertSame(['gatewayMerchantId' => self::GOOGLE_GATEWAY_MERCHANT_ID, 'environment' => 'PRODUCTION', 'merchantId' => 'BCR2DN4T000000'], self::publicConfigs($client)['google_pay']);
    }

    public function testAGooglePayEnvironmentSetOnTheMethodWinsOverTheSandboxFlag(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client, ['sandbox' => false, 'googlePayEnvironment' => 'TEST']);

        self::assertSame('TEST', self::publicConfigs($client)['google_pay']['environment']);
    }

    public function testOtherMethodsShowNoWalletSettingsAndNoMethodShowsTheDomainAssociation(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        self::createApplePayMethod($client, ['applePayDomainAssociation' => self::DOMAIN_ASSOCIATION]);

        $configs = self::publicConfigs($client);

        self::assertSame(['sandbox' => true], $configs['apple_pay']);
        self::assertSame(['sandbox' => true], $configs[self::OPAYO_CARD]);
        self::assertSame(['sandbox' => true], $configs[self::OPAYO_PAYPAL]);
        self::assertStringNotContainsString('7B2270', $client->request('GET', '/payment_methods')->getContent());
    }

    public function testAdminsSeeOnlyTheSettingsOfTheMethodsKind(): void
    {
        $client = static::createClient();
        $created = self::createApplePayMethod($client, ['applePayDomainAssociation' => self::DOMAIN_ASSOCIATION]);
        $google = self::createGooglePayMethod($client);

        self::assertSame(['vendorName', 'integrationKey', 'integrationPassword', 'sandbox', 'applePayDomainAssociation'], array_keys($created['gatewayConfig']));
        self::assertSame(self::DOMAIN_ASSOCIATION, $created['gatewayConfig']['applePayDomainAssociation']);
        self::assertSame(['vendorName', 'integrationKey', 'integrationPassword', 'sandbox', 'googlePayGatewayMerchantId', 'googlePayMerchantId', 'googlePayEnvironment'], array_keys($google['gatewayConfig']));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'google pay without the gateway merchant id' => ['google_pay', ['googlePayGatewayMerchantId' => null], 'gatewayConfig.googlePayGatewayMerchantId'];
        yield 'live google pay without google\'s merchant id' => ['google_pay', ['sandbox' => false], 'gatewayConfig.googlePayMerchantId'];
        yield 'production google pay without google\'s merchant id' => ['google_pay', ['googlePayEnvironment' => 'PRODUCTION'], 'gatewayConfig.googlePayMerchantId'];
        yield 'an unknown google pay environment' => ['google_pay', ['googlePayEnvironment' => 'LIVE'], 'gatewayConfig.googlePayEnvironment'];
        yield 'a google pay setting on a card method' => ['card', ['googlePayGatewayMerchantId' => '0123'], 'gatewayConfig.googlePayGatewayMerchantId'];
        yield 'the apple pay domain file on a google pay method' => ['google_pay', ['applePayDomainAssociation' => self::DOMAIN_ASSOCIATION], 'gatewayConfig.applePayDomainAssociation'];
        yield 'a domain file that is not text' => ['apple_pay', ['applePayDomainAssociation' => 12], 'gatewayConfig.applePayDomainAssociation'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigs')]
    public function testAnInvalidWalletSettingIsRefused(string $kind, array $config, string $path): void
    {
        $client = static::createClient();

        $response = $client->request('POST', '/payment_methods', self::ADMIN + ['json' => [
            'code' => 'wallet',
            'name' => 'Wallet',
            'gatewayFactory' => 'opayo',
            'kind' => $kind,
            'gatewayConfig' => array_filter($config + ['googlePayGatewayMerchantId' => 'google_pay' === $kind ? self::GOOGLE_GATEWAY_MERCHANT_ID : null] + self::opayoCredentials(), static fn (mixed $value): bool => null !== $value),
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$path], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function publicConfigs(Client $client): array
    {
        $response = $client->request('GET', '/payment_methods');
        self::assertResponseIsSuccessful();

        return array_column($response->toArray()['member'], 'publicConfig', 'code');
    }
}
