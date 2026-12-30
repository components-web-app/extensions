<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment;

final class FakeProvider
{
    public const string API_KEY = 'fake-api-key-5f2b9c';
    public const string GOOD_KEY = 'fake-good-key-7d1e4a';

    public static bool $unreachable = false;

    public static bool $refuseRefunds = false;

    public static bool $unconfirmedRefunds = false;

    /**
     * @var list<string>
     */
    public static array $outcomes = [];

    /**
     * @var array<string, string>
     */
    public static array $statuses = [];

    /**
     * @var array<string, string>
     */
    public static array $tokens = [];

    /**
     * @var list<array{call: string, payment: ?string, payload?: array<string, mixed>, returnUrl?: string, browser?: bool, inTransaction?: ?bool, amount?: int}>
     */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$unreachable = false;
        self::$refuseRefunds = false;
        self::$unconfirmedRefunds = false;
        self::$outcomes = [];
        self::$statuses = [];
        self::$tokens = [];
        self::$calls = [];
    }

    /**
     * @return list<string>
     */
    public static function callNames(): array
    {
        return array_column(self::$calls, 'call');
    }

    public static function answerWith(string ...$outcomes): void
    {
        array_push(self::$outcomes, ...$outcomes);
    }

    public static function issueToken(string $transactionId): string
    {
        return self::$tokens[$transactionId] = 'tok-' . bin2hex(random_bytes(8));
    }

    public static function settle(string $transactionId, string $status): void
    {
        self::$statuses[$transactionId] = $status;
    }
}
