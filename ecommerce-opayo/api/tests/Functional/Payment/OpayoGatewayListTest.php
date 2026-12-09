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

use Silverback\EcommerceOpayoBundle\OpayoGatewayFactory;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Contracts\HttpClient\ResponseInterface;

class OpayoGatewayListTest extends FunctionalTestCase
{
    public function testAdminsListTheInstalledGatewaysWithTheirSettings(): void
    {
        $client = static::createClient();

        $response = $client->request('GET', '/payment_gateways', self::ADMIN);

        self::assertResponseIsSuccessful();
        $gateways = [];
        foreach ($response->toArray()['member'] as $gateway) {
            $gateways[$gateway['name']] = $gateway;
        }
        self::assertContains(OpayoGatewayFactory::NAME, array_keys($gateways));
        self::assertSame('Opayo Pi', $gateways['opayo']['label']);
        self::assertSame(['card', 'paypal', 'apple_pay', 'google_pay'], $gateways['opayo']['kinds']);
        self::assertSame(
            ['name' => 'integrationKey', 'label' => 'Integration key', 'type' => 'string', 'required' => true, 'secret' => true, 'public' => false, 'kinds' => []],
            $gateways['opayo']['configFields'][1],
        );
        self::assertSame(
            ['name' => 'applePayDomainAssociation', 'label' => 'Apple Pay domain verification file', 'type' => 'text', 'required' => false, 'secret' => false, 'public' => false, 'kinds' => ['apple_pay']],
            $gateways['opayo']['configFields'][4],
        );
        self::assertSame(['vendorName', 'integrationKey', 'integrationPassword', 'sandbox', 'applePayDomainAssociation', 'googlePayGatewayMerchantId', 'googlePayMerchantId', 'googlePayEnvironment'], array_column($gateways['opayo']['configFields'], 'name'));
        self::assertSame([[], [], [], [], ['apple_pay'], ['google_pay'], ['google_pay'], ['google_pay']], array_column($gateways['opayo']['configFields'], 'kinds'));
        self::assertSame(['no-store', 'private'], self::directives($response));
    }

    private static function directives(ResponseInterface $response): array
    {
        $directives = array_map('trim', explode(',', $response->getHeaders(false)['cache-control'][0]));
        sort($directives);

        return $directives;
    }
}
