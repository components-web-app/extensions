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
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Tests\Functional\Basket\BasketTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class CouponAdminTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_an_admin_can_create_read_change_and_delete_a_coupon(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);

        $coupon = self::postAsAdmin($client, '/coupons', [
            'code' => 'summer15',
            'type' => 'percentage',
            'value' => 15,
            'minimumSubtotal' => 2000,
            'variants' => [$variant['@id']],
            'usageLimit' => 100,
            'usageLimitPerCustomer' => 1,
            'startsAt' => '2026-06-01T00:00:00+00:00',
            'endsAt' => '2026-09-01T00:00:00+00:00',
        ]);
        self::assertSame('SUMMER15', $coupon['code']);
        self::assertSame('percentage', $coupon['type']);
        self::assertSame(15, $coupon['value']);
        self::assertSame(2000, $coupon['minimumSubtotal']);
        self::assertSame([$variant['@id']], $coupon['variants']);
        self::assertSame(100, $coupon['usageLimit']);
        self::assertSame(1, $coupon['usageLimitPerCustomer']);
        self::assertSame('2026-06-01T00:00:00+00:00', $coupon['startsAt']);
        self::assertSame('2026-09-01T00:00:00+00:00', $coupon['endsAt']);

        self::assertSame([$coupon['@id']], array_column($client->request('GET', '/coupons', self::ADMIN)->toArray()['member'], '@id'));
        $client->request('PATCH', $coupon['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['type' => 'fixed', 'value' => 500, 'variants' => []]]);
        self::assertResponseIsSuccessful();
        $read = $client->request('GET', $coupon['@id'], self::ADMIN)->toArray();
        self::assertSame(['fixed', 500, []], [$read['type'], $read['value'], $read['variants']]);

        $client->request('DELETE', $coupon['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', $coupon['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_window_given_with_an_offset_is_stored_and_compared_in_utc(): void
    {
        $defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $client = static::createClient();
            $variant = self::createVariant($client, 'bee-pdf', 2000);
            $now = new \DateTimeImmutable('@' . time());
            $startsAt = $now->modify('-1 hour');
            $endsAt = $now->modify('+1 hour');

            $coupon = self::postAsAdmin($client, '/coupons', [
                'code' => 'NOW',
                'type' => 'fixed',
                'value' => 500,
                'startsAt' => $startsAt->setTimezone(new \DateTimeZone('+05:00'))->format(\DATE_ATOM),
                'endsAt' => $endsAt->setTimezone(new \DateTimeZone('-05:00'))->format(\DATE_ATOM),
            ]);

            self::assertSame([$startsAt->format(\DATE_ATOM), $endsAt->format(\DATE_ATOM)], [$coupon['startsAt'], $coupon['endsAt']]);
            $read = $client->request('GET', $coupon['@id'], self::ADMIN)->toArray();
            self::assertSame([$startsAt->format(\DATE_ATOM), $endsAt->format(\DATE_ATOM)], [$read['startsAt'], $read['endsAt']]);
            $basket = self::createBasket($client);
            self::addLine($client, $basket, $variant, 1);
            $applied = $client->request('POST', $basket['@id'] . '/coupon', ['json' => ['code' => 'NOW']]);
            self::assertResponseStatusCodeSame(200);
            self::assertSame(500, $applied->toArray()['discount']);
        } finally {
            date_default_timezone_set($defaultTimezone);
        }
    }

    public function test_the_list_is_in_code_order_and_search_matches_part_of_a_code_whatever_the_case(): void
    {
        $client = static::createClient();
        self::postAsAdmin($client, '/coupons', ['code' => 'WINTER5', 'type' => 'percentage', 'value' => 5]);
        self::postAsAdmin($client, '/coupons', ['code' => 'SUMMER10', 'type' => 'percentage', 'value' => 10]);
        self::postAsAdmin($client, '/coupons', ['code' => 'SUMMER20', 'type' => 'percentage', 'value' => 20]);

        self::assertSame(['SUMMER10', 'SUMMER20', 'WINTER5'], self::codes($client, '/coupons'));
        self::assertSame(['SUMMER10', 'SUMMER20'], self::codes($client, '/coupons?search=summer'));
        self::assertSame(['WINTER5'], self::codes($client, '/coupons?search=ter'));
        self::assertSame([], self::codes($client, '/coupons?search=%25'));
    }

    public function test_the_list_sorts_by_code_or_by_the_end_of_the_window(): void
    {
        $client = static::createClient();
        self::postAsAdmin($client, '/coupons', ['code' => 'AUTUMN', 'type' => 'percentage', 'value' => 5, 'endsAt' => '2026-12-01T00:00:00+00:00']);
        self::postAsAdmin($client, '/coupons', ['code' => 'BLACKFRIDAY', 'type' => 'percentage', 'value' => 10, 'endsAt' => '2026-11-30T00:00:00+00:00']);
        self::postAsAdmin($client, '/coupons', ['code' => 'CHRISTMAS', 'type' => 'percentage', 'value' => 20, 'endsAt' => '2026-12-25T00:00:00+00:00']);

        self::assertSame(['CHRISTMAS', 'BLACKFRIDAY', 'AUTUMN'], self::codes($client, '/coupons?order[code]=desc'));
        self::assertSame(['BLACKFRIDAY', 'AUTUMN', 'CHRISTMAS'], self::codes($client, '/coupons?order[endsAt]=asc'));
        self::assertSame(['CHRISTMAS', 'AUTUMN', 'BLACKFRIDAY'], self::codes($client, '/coupons?order[endsAt]=desc'));

        $client->request('GET', '/coupons?order[code]=sideways', self::ADMIN);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return list<string>
     */
    private static function codes(Client $client, string $url): array
    {
        $response = $client->request('GET', $url, self::ADMIN);
        self::assertResponseIsSuccessful();

        return array_column($response->toArray()['member'], 'code');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function nonAdmins(): iterable
    {
        yield 'an anonymous visitor' => [[], 401];
        yield 'a customer' => [self::CUSTOMER, 403];
    }

    #[DataProvider('nonAdmins')]
    public function test_only_admins_can_see_or_manage_coupons(array $auth, int $status): void
    {
        $client = static::createClient();
        $coupon = self::postAsAdmin($client, '/coupons', ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);

        $client->request('GET', '/coupons', $auth);
        self::assertResponseStatusCodeSame($status);
        $client->request('GET', $coupon['@id'], $auth);
        self::assertResponseStatusCodeSame($status);
        $client->request('POST', '/coupons', $auth + ['json' => ['code' => 'MINE', 'type' => 'percentage', 'value' => 100]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('PATCH', $coupon['@id'], $auth + self::MERGE_PATCH + ['json' => ['value' => 100]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('DELETE', $coupon['@id'], $auth);
        self::assertResponseStatusCodeSame($status);
    }

    public function test_codes_are_unique_ignoring_case(): void
    {
        $client = static::createClient();
        self::postAsAdmin($client, '/coupons', ['code' => 'Summer10', 'type' => 'percentage', 'value' => 10]);

        $response = $client->request('POST', '/coupons', self::ADMIN + ['json' => ['code' => ' SUMMER10', 'type' => 'fixed', 'value' => 100]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['code'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidCoupons(): iterable
    {
        yield 'a blank code' => [['code' => ' '], 'code'];
        yield 'a percentage of zero' => [['type' => 'percentage', 'value' => 0], 'value'];
        yield 'a percentage over 100' => [['type' => 'percentage', 'value' => 101], 'value'];
        yield 'a fixed amount of zero' => [['type' => 'fixed', 'value' => 0], 'value'];
        yield 'a negative minimum subtotal' => [['minimumSubtotal' => -1], 'minimumSubtotal'];
        yield 'a usage limit of zero' => [['usageLimit' => 0], 'usageLimit'];
        yield 'a per-customer usage limit of zero' => [['usageLimitPerCustomer' => 0], 'usageLimitPerCustomer'];
        yield 'an end before the start' => [['startsAt' => '2026-06-01T00:00:00+00:00', 'endsAt' => '2026-06-01T00:00:00+00:00'], 'endsAt'];
    }

    #[DataProvider('invalidCoupons')]
    public function test_invalid_coupons_are_rejected(array $fields, string $propertyPath): void
    {
        $client = static::createClient();

        $response = $client->request('POST', '/coupons', self::ADMIN + ['json' => $fields + ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$propertyPath], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }
}
