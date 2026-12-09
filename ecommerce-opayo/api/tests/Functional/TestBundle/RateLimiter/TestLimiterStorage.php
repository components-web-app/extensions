<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\RateLimiter;

use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * Keeps limiter state across the kernel reboots between a test's requests, until the test ends.
 */
final class TestLimiterStorage implements StorageInterface
{
    /**
     * @var array<string, string>
     */
    private static array $states = [];

    public static function reset(): void
    {
        self::$states = [];
    }

    public function save(LimiterStateInterface $limiterState): void
    {
        self::$states[$limiterState->getId()] = serialize($limiterState);
    }

    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        $state = isset(self::$states[$limiterStateId]) ? unserialize(self::$states[$limiterStateId]) : null;

        return $state instanceof LimiterStateInterface ? $state : null;
    }

    public function delete(string $limiterStateId): void
    {
        unset(self::$states[$limiterStateId]);
    }
}
