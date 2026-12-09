<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Money;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Money\LargestRemainder;

class LargestRemainderTest extends TestCase
{
    public function test_a_bundle_price_is_split_by_list_price_to_the_penny(): void
    {
        $shares = LargestRemainder::allocate(4699, ['bee' => 1299, 'abc' => 2499, 'tide' => 799, 'cbc' => 499]);

        self::assertSame(['bee' => 1198, 'abc' => 2304, 'tide' => 737, 'cbc' => 460], $shares);
    }

    /**
     * @return iterable<string, array{int, array<int, int>, array<int, int>}>
     */
    public static function allocations(): iterable
    {
        yield 'nothing to allocate' => [0, [100, 200], [0, 0]];
        yield 'everything to one weight' => [999, [0, 5, 0], [0, 999, 0]];
        yield 'an equal split with a penny left over goes to the first' => [100, [1, 1, 1], [34, 33, 33]];
        yield 'an exact split' => [300, [1, 2], [100, 200]];
        yield 'nothing to weights that are all zero' => [0, [0, 0], [0, 0]];
    }

    /**
     * @param array<int, int> $weights
     * @param array<int, int> $expected
     */
    #[DataProvider('allocations')]
    public function test_shares_add_up_to_the_amount(int $amount, array $weights, array $expected): void
    {
        $shares = LargestRemainder::allocate($amount, $weights);

        self::assertSame($expected, $shares);
        self::assertSame($amount, array_sum($shares));
    }

    public function test_random_splits_always_add_up_and_stay_within_a_penny_of_the_exact_share(): void
    {
        mt_srand(20261123);
        for ($run = 0; $run < 500; ++$run) {
            $weights = array_map(static fn (): int => mt_rand(0, 10000), range(1, mt_rand(1, 8)));
            $weights[0] = max(1, $weights[0]);
            $amount = mt_rand(0, 1_000_000);
            $total = array_sum($weights);

            $shares = LargestRemainder::allocate($amount, $weights);

            self::assertSame($amount, array_sum($shares));
            foreach ($weights as $key => $weight) {
                self::assertLessThan(1, abs($shares[$key] - $amount * $weight / $total));
            }
        }
    }

    /**
     * @return iterable<string, array{int, array<int, int>}>
     */
    public static function invalid(): iterable
    {
        yield 'a negative amount' => [-1, [1]];
        yield 'a negative weight' => [10, [5, -1]];
        yield 'an amount for weights that are all zero' => [10, [0, 0]];
        yield 'no weights' => [10, []];
    }

    /**
     * @param array<int, int> $weights
     */
    #[DataProvider('invalid')]
    public function test_impossible_allocations_are_refused(int $amount, array $weights): void
    {
        $this->expectException(\InvalidArgumentException::class);

        LargestRemainder::allocate($amount, $weights);
    }

    public function test_an_amount_that_would_overflow_is_refused(): void
    {
        $this->expectException(\OverflowException::class);

        LargestRemainder::allocate(\PHP_INT_MAX, [2, 1]);
    }
}
