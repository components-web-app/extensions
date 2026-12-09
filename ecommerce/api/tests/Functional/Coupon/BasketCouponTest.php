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
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Coupon\TestCouponUsage;
use Symfony\Contracts\HttpClient\ResponseInterface;

class BasketCouponTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_applying_a_code_shows_the_discount_and_total_beside_the_subtotal(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);

        $response = self::applyCode($client, $basket, ' save10 ');

        self::assertResponseStatusCodeSame(200);
        $applied = $response->toArray();
        self::assertSame($basket['@id'], $applied['@id']);
        self::assertSame([2000, 200, 1800, 'SAVE10', null], [$applied['subtotal'], $applied['discount'], $applied['total'], $applied['couponCode'], $applied['couponProblem']]);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([2000, 200, 1800, 'SAVE10', null], [$read['subtotal'], $read['discount'], $read['total'], $read['couponCode'], $read['couponProblem']]);
    }

    public function test_a_basket_without_a_code_has_no_discount(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2598);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);

        $read = $client->request('GET', $basket['@id'])->toArray();

        self::assertSame([2598, 0, 2598, null, null], [$read['subtotal'], $read['discount'], $read['total'], $read['couponCode'], $read['couponProblem']]);
    }

    public function test_a_percentage_discount_is_rounded_in_the_customers_favour(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2997);
        self::createCoupon($client, ['code' => 'SAVE15', 'type' => 'percentage', 'value' => 15]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);

        $applied = self::applyCode($client, $basket, 'SAVE15')->toArray();

        self::assertSame([2997, 450, 2547], [$applied['subtotal'], $applied['discount'], $applied['total']]);
    }

    public function test_a_coupon_limited_to_variants_discounts_only_those_lines_and_never_more_than_them(): void
    {
        $client = static::createClient();
        $eligible = self::createVariant($client, 'bee-pdf', 1299);
        $other = self::createVariant($client, 'abc-pdf', 2499);
        self::createCoupon($client, ['code' => 'BEE20', 'type' => 'fixed', 'value' => 2000, 'variants' => [$eligible['@id']]]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $eligible, 1);
        self::addLine($client, $basket, $other, 1);

        $applied = self::applyCode($client, $basket, 'BEE20')->toArray();

        self::assertSame([3798, 1299, 2499], [$applied['subtotal'], $applied['discount'], $applied['total']]);
    }

    /**
     * @return iterable<string, array{?array<string, mixed>, bool, int, int, array<string, mixed>, string}>
     */
    public static function unusableCodes(): iterable
    {
        yield 'an unknown code' => [null, false, 0, 0, [], 'This code is not valid.'];
        yield 'an expired code' => [['endsAt' => '-1 minute'], false, 0, 0, [], 'This code is not valid.'];
        yield 'a code that is not valid yet' => [['startsAt' => '+1 day'], false, 0, 0, [], 'This code is not valid.'];
        yield 'a basket below the minimum subtotal' => [['minimumSubtotal' => 2000], false, 0, 0, [], 'Spend at least €20.00 to use this code.'];
        yield 'a code for variants not in the basket' => [[], true, 0, 0, [], 'This code does not apply to anything in your basket.'];
        yield 'a code that has been used up' => [['usageLimit' => 2], false, 2, 0, [], 'This code has been used up.'];
        yield 'a code the customer has used up' => [['usageLimitPerCustomer' => 1], false, 1, 1, self::CUSTOMER, 'You have already used this code.'];
    }

    /**
     * @param array<string, mixed>|null $coupon
     */
    #[DataProvider('unusableCodes')]
    public function test_an_unusable_code_is_rejected_with_the_reason_and_not_applied(?array $coupon, bool $forOtherVariant, int $uses, int $customerUses, array $auth, string $message): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        if (null !== $coupon) {
            if ($forOtherVariant) {
                $coupon['variants'] = [self::createVariant($client, 'abc-pdf', 2499)['@id']];
            }
            self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10] + $coupon);
        }
        TestCouponUsage::record('SAVE10', $uses - $customerUses);
        TestCouponUsage::record('SAVE10', $customerUses, 'customer');
        $basket = self::createBasket($client, $auth);
        self::addLine($client, $basket, $variant, 1, $auth);

        $response = self::applyCode($client, $basket, 'SAVE10', $auth);

        self::assertResponseStatusCodeSame(422);
        $violations = $response->toArray(false)['violations'];
        self::assertSame([['code', $message]], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $violations));
        $read = $client->request('GET', $basket['@id'], $auth)->toArray();
        self::assertSame([null, 0, 1299], [$read['couponCode'], $read['discount'], $read['total']]);
    }

    public function test_a_blank_code_is_rejected(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client);

        $response = $client->request('POST', $basket['@id'] . '/coupon', ['json' => ['code' => '']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['code'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_a_basket_has_one_code_and_applying_another_replaces_it(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        self::createCoupon($client, ['code' => 'FIVER', 'type' => 'fixed', 'value' => 500]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);
        self::applyCode($client, $basket, 'SAVE10');

        $applied = self::applyCode($client, $basket, 'FIVER')->toArray();
        self::assertSame(['FIVER', 500], [$applied['couponCode'], $applied['discount']]);

        self::applyCode($client, $basket, 'NOPE');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('FIVER', $client->request('GET', $basket['@id'])->toArray()['couponCode']);
    }

    public function test_removing_the_code_removes_the_discount(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);
        self::applyCode($client, $basket, 'SAVE10');

        $client->request('DELETE', $basket['@id'] . '/coupon');

        self::assertResponseStatusCodeSame(204);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([null, 0, 2000, null], [$read['couponCode'], $read['discount'], $read['total'], $read['couponProblem']]);
    }

    public function test_a_basket_that_stops_qualifying_keeps_the_code_with_no_discount_and_says_why(): void
    {
        $client = static::createClient();
        $first = self::createVariant($client, 'bee-pdf', 1299);
        $second = self::createVariant($client, 'abc-pdf', 999);
        $coupon = self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10, 'minimumSubtotal' => 2000]);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $first, 1);
        $line = self::addLine($client, $basket, $second, 1);
        self::assertSame(230, self::applyCode($client, $basket, 'SAVE10')->toArray()['discount']);

        $client->request('DELETE', $line['@id']);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame(['SAVE10', 0, 1299, 'Spend at least €20.00 to use this code.'], [$read['couponCode'], $read['discount'], $read['total'], $read['couponProblem']]);

        self::addLine($client, $basket, $second, 1);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame(['SAVE10', 230, 2068, null], [$read['couponCode'], $read['discount'], $read['total'], $read['couponProblem']]);

        $jar = $client->getKernelBrowser()->getCookieJar();
        $guestCookie = $jar->get(self::BASKET_COOKIE);
        self::assertNotNull($guestCookie);
        self::forgetCookies($client);
        $client->request('PATCH', $coupon['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['endsAt' => (new \DateTimeImmutable('-1 minute'))->format(\DATE_ATOM)]]);
        self::assertResponseIsSuccessful();
        $jar->set($guestCookie);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame(['SAVE10', 0, 2298, 'This code is not valid.'], [$read['couponCode'], $read['discount'], $read['total'], $read['couponProblem']]);
    }

    public function test_the_per_customer_limit_is_checked_once_a_guest_signs_in(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::createCoupon($client, ['code' => 'ONCE', 'type' => 'fixed', 'value' => 500, 'usageLimitPerCustomer' => 1]);
        TestCouponUsage::record('ONCE', 1, 'customer');
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);
        self::assertSame(500, self::applyCode($client, $basket, 'ONCE')->toArray()['discount']);

        $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['username' => 'customer', 'password' => 'customer'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(204);

        $read = $client->request('GET', '/baskets/current', self::CUSTOMER)->toArray();
        self::assertSame(['ONCE', 0, 2000, 'You have already used this code.'], [$read['couponCode'], $read['discount'], $read['total'], $read['couponProblem']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function ownersAndStrangers(): iterable
    {
        yield 'a guest basket and another guest' => [[], []];
        yield 'a customer basket and another customer' => [self::CUSTOMER, self::OTHER_CUSTOMER];
        yield 'a guest basket and an admin' => [[], self::ADMIN];
        yield 'a customer basket and an admin' => [self::CUSTOMER, self::ADMIN];
    }

    #[DataProvider('ownersAndStrangers')]
    public function test_only_the_owner_can_apply_or_remove_a_code(array $owner, array $stranger): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::createCoupon($client, ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client, $owner);
        self::addLine($client, $basket, $variant, 1, $owner);
        self::applyCode($client, $basket, 'SAVE10', $owner);
        $jar = $client->getKernelBrowser()->getCookieJar();
        $ownerCookie = $jar->get(self::BASKET_COOKIE);
        self::forgetCookies($client);

        self::applyCode($client, $basket, 'SAVE10', $stranger);
        self::assertResponseStatusCodeSame(404);
        $client->request('DELETE', $basket['@id'] . '/coupon', $stranger);
        self::assertResponseStatusCodeSame(404);

        if (null !== $ownerCookie) {
            $jar->set($ownerCookie);
        }
        self::assertSame('SAVE10', $client->request('GET', $basket['@id'], $owner)->toArray()['couponCode']);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function createCoupon(Client $client, array $fields): array
    {
        foreach (['startsAt', 'endsAt'] as $date) {
            if (isset($fields[$date])) {
                $fields[$date] = (new \DateTimeImmutable($fields[$date]))->format(\DATE_ATOM);
            }
        }

        return self::postAsAdmin($client, '/coupons', $fields);
    }

    /**
     * @param array<string, mixed> $basket
     * @param array<string, mixed> $auth
     */
    private static function applyCode(Client $client, array $basket, string $code, array $auth = []): ResponseInterface
    {
        return $client->request('POST', $basket['@id'] . '/coupon', $auth + ['json' => ['code' => $code]]);
    }
}
