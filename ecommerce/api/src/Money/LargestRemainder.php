<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Money;

/**
 * Splits an amount in minor units by weight so the shares add up to it exactly: each share is rounded down, then the
 * pennies left over go one each to the largest remainders, the earlier key first on a tie.
 */
final class LargestRemainder
{
    /**
     * @template K of array-key
     *
     * @param array<K, int> $weights
     *
     * @return array<K, int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('The amount to allocate cannot be negative.');
        }
        $total = 0;
        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new \InvalidArgumentException('A weight cannot be negative.');
            }
            $total += $weight;
        }
        if (0 === $total) {
            if (0 === $amount) {
                return array_map(static fn (): int => 0, $weights);
            }
            throw new \InvalidArgumentException('An amount can only be allocated to weights that add up to more than zero.');
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $key => $weight) {
            if (0 !== $weight && $amount > intdiv(\PHP_INT_MAX, $weight)) {
                throw new \OverflowException('The amount is too large to allocate.');
            }
            $shares[$key] = intdiv($amount * $weight, $total);
            $remainders[$key] = ($amount * $weight) % $total;
        }

        $positions = array_flip(array_keys($weights));
        $keys = array_keys($weights);
        usort($keys, static fn (int|string $a, int|string $b): int => [$remainders[$b], $positions[$a]] <=> [$remainders[$a], $positions[$b]]);
        $left = $amount - array_sum($shares);
        for ($i = 0; $i < $left; ++$i) {
            ++$shares[$keys[$i]];
        }

        return $shares;
    }
}
