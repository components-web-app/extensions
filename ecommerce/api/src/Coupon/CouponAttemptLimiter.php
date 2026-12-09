<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Coupon;

use Silverback\EcommerceBundle\Entity\Basket;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Counts every coupon code tried, against the basket and against the client's IP address.
 */
final readonly class CouponAttemptLimiter
{
    public const string TOO_MANY = 'Too many codes have been tried. Please wait a few minutes before trying again.';

    public function __construct(
        private RequestStack $requestStack,
        private ?RateLimiterFactoryInterface $perBasket = null,
        private ?RateLimiterFactoryInterface $perClient = null,
    ) {
    }

    public function consume(Basket $basket): void
    {
        $limits = [];
        if (null !== $this->perBasket) {
            $limits[] = $this->perBasket->create((string) $basket->getId())->consume();
        }
        $ip = $this->requestStack->getMainRequest()?->getClientIp();
        if (null !== $this->perClient && null !== $ip) {
            $limits[] = $this->perClient->create($ip)->consume();
        }

        $refused = array_filter($limits, static fn (RateLimit $limit): bool => !$limit->isAccepted());
        if ([] === $refused) {
            return;
        }
        $retryAt = max(array_map(static fn (RateLimit $limit): int => $limit->getRetryAfter()->getTimestamp(), $refused));

        throw new TooManyRequestsHttpException(max(1, $retryAt - time()), self::TOO_MANY);
    }
}
