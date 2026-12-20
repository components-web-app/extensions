<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Payment\AppOrigin;

class AppOriginTest extends TestCase
{
    #[DataProvider('origins')]
    public function test_an_origin_has_no_problem(string $origin): void
    {
        self::assertNull((new AppOrigin($origin))->problem());
        self::assertSame($origin, (new AppOrigin($origin))->value());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function origins(): iterable
    {
        yield ['https://example.com'];
        yield ['https://localhost:8690'];
    }

    #[DataProvider('missing')]
    public function test_a_missing_origin_says_what_to_set(?string $origin): void
    {
        $problem = (string) (new AppOrigin($origin))->problem();

        self::assertStringStartsWith('The shop\'s web address is not set. Set ECOMMERCE_APP_ORIGIN', $problem);
        $this->expectExceptionObject(new \LogicException($problem));

        (new AppOrigin($origin))->value();
    }

    /**
     * @return iterable<array{?string}>
     */
    public static function missing(): iterable
    {
        yield [null];
        yield [''];
        yield ['https://'];
    }

    public function test_an_invalid_origin_is_named(): void
    {
        self::assertStringStartsWith('The shop\'s web address "example.com/" is not valid. Set ECOMMERCE_APP_ORIGIN', (string) (new AppOrigin('example.com/'))->problem());
    }
}
