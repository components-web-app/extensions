<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Log;

use Psr\Log\AbstractLogger;

final class TestLogger extends AbstractLogger
{
    /**
     * @var list<array{level: string, message: string, context: array<array-key, mixed>}>
     */
    private static array $records = [];

    public static function reset(): void
    {
        self::$records = [];
    }

    /**
     * @return list<array{level: string, message: string, context: array<array-key, mixed>}>
     */
    public static function records(?string $level = null): array
    {
        return array_values(array_filter(self::$records, static fn (array $record): bool => null === $level || $record['level'] === $level));
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        self::$records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }
}
