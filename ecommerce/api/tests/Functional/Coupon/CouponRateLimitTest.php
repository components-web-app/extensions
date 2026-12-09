<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Coupon;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Tests\Functional\Basket\BasketTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CouponRateLimitTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_a_basket_can_try_ten_codes_in_ten_minutes(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::postAsAdmin($client, '/coupons', ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);
        for ($try = 1; $try <= 10; ++$try) {
            self::applyCode($client, $basket, 'GUESS' . $try);
            self::assertResponseStatusCodeSame(422);
        }

        $response = self::applyCode($client, $basket, 'SAVE10');

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $response->getHeaders(false)['retry-after'][0]);
        self::assertNull($client->request('GET', $basket['@id'])->toArray()['couponCode']);

        $client->getKernelBrowser()->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        self::applyCode($client, $basket, 'SAVE10');
        self::assertResponseStatusCodeSame(429);
    }

    public function test_a_client_can_try_ten_codes_in_ten_minutes_across_baskets(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::postAsAdmin($client, '/coupons', ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        for ($basketNumber = 1; $basketNumber <= 2; ++$basketNumber) {
            self::forgetCookies($client);
            $basket = self::createBasket($client);
            for ($try = 1; $try <= 5; ++$try) {
                self::applyCode($client, $basket, 'GUESS' . $try);
                self::assertResponseStatusCodeSame(422);
            }
        }
        self::forgetCookies($client);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);

        self::applyCode($client, $basket, 'SAVE10');
        self::assertResponseStatusCodeSame(429);

        $client->getKernelBrowser()->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        self::assertSame('SAVE10', self::applyCode($client, $basket, 'SAVE10')->toArray()['couponCode']);
    }

    /**
     * @param array<string, mixed> $basket
     */
    private static function applyCode(Client $client, array $basket, string $code): ResponseInterface
    {
        return $client->request('POST', $basket['@id'] . '/coupon', ['json' => ['code' => $code]]);
    }
}
