<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class ApplePayDomainAssociationTest extends FunctionalTestCase
{
    private const string PATH = '/apple-pay/domain-association';
    private const string DOMAIN_ASSOCIATION = "7B227073-domain-association-file\n";

    public function testItServesTheEnabledApplePayMethodsFileAsPlainText(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client, ['applePayDomainAssociation' => self::DOMAIN_ASSOCIATION]);

        $response = $client->request('GET', self::PATH);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::DOMAIN_ASSOCIATION, $response->getContent());
        self::assertSame('text/plain; charset=UTF-8', $response->getHeaders()['content-type'][0]);
        self::assertSame('max-age=300, public, s-maxage=300', $response->getHeaders()['cache-control'][0]);
        self::assertArrayNotHasKey('location', $response->getHeaders());
    }

    public function testItIsNotFoundWithoutAnEnabledApplePayMethod(): void
    {
        $client = static::createClient();

        $client->request('GET', self::PATH);
        self::assertResponseStatusCodeSame(404);

        self::createApplePayMethod($client, ['applePayDomainAssociation' => self::DOMAIN_ASSOCIATION], ['enabled' => false]);
        $client->request('GET', self::PATH);
        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsNotFoundWhenTheApplePayMethodHasNoFile(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);

        $response = $client->request('GET', self::PATH);

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString(FakeProvider::API_KEY, $response->getContent(false));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $extra
     */
    private static function createApplePayMethod(Client $client, array $config = [], array $extra = []): void
    {
        self::postAsAdmin($client, '/payment_methods', $extra + [
            'code' => 'apple-pay',
            'name' => 'Apple Pay',
            'gatewayFactory' => FakeGatewayFactory::NAME,
            'kind' => 'apple_pay',
            'gatewayConfig' => $config + ['apiKey' => FakeProvider::API_KEY],
        ]);
    }
}
