<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Review;

use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Review\ReviewRequestSenderInterface;

/**
 * Passes requests on to the bundle's sender, except for the orders a test names.
 */
final class TestReviewRequestSender implements ReviewRequestSenderInterface
{
    /** @var array<string, string> */
    private static array $outcomes = [];

    private static bool $off = false;

    public function __construct(private readonly ReviewRequestSenderInterface $inner)
    {
    }

    public static function nothingToReview(string $number): void
    {
        self::$outcomes[$number] = 'nothing';
    }

    public static function fail(string $number): void
    {
        self::$outcomes[$number] = 'fail';
    }

    public static function switchOff(): void
    {
        self::$off = true;
    }

    public static function reset(): void
    {
        self::$outcomes = [];
        self::$off = false;
    }

    public function isEnabled(): bool
    {
        return !self::$off && $this->inner->isEnabled();
    }

    public function send(Order $order): bool
    {
        return match (self::$outcomes[$order->getNumber()] ?? null) {
            'nothing' => false,
            'fail' => throw new \RuntimeException('The test mailing service is unreachable.'),
            default => $this->inner->send($order),
        };
    }
}
