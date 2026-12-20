<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Status;

use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ShopStatusTest extends FunctionalTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['TEST_APP_ORIGIN']);
        parent::tearDown();
    }

    public function test_a_shop_that_knows_its_web_address_has_no_problem(): void
    {
        $status = static::createClient()->request('GET', '/shop_status', self::ADMIN);

        self::assertResponseIsSuccessful();
        self::assertSame(['appOriginProblem' => null], array_intersect_key($status->toArray(), ['appOriginProblem' => true]));
    }

    public function test_an_invalid_web_address_is_reported_with_what_to_set(): void
    {
        $_SERVER['TEST_APP_ORIGIN'] = 'https://example.com/shop';

        $status = static::createClient()->request('GET', '/shop_status', self::ADMIN)->toArray();

        self::assertStringContainsString('"https://example.com/shop" is not valid', $status['appOriginProblem']);
        self::assertStringContainsString('ECOMMERCE_APP_ORIGIN', $status['appOriginProblem']);
    }

    public function test_only_admins_read_it(): void
    {
        $client = static::createClient();

        $client->request('GET', '/shop_status', self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/shop_status');
        self::assertResponseStatusCodeSame(401);
    }
}
