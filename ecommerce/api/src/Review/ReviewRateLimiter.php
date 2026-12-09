<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Review;

use Silverback\EcommerceBundle\Model\CustomerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Counts every review sent, accepted or refused, against the customer and against the client's IP address.
 */
final readonly class ReviewRateLimiter
{
    public const string TOO_MANY = 'You have sent too many reviews. Please wait a while before sending another.';

    public function __construct(
        private RequestStack $requestStack,
        private ?RateLimiterFactoryInterface $perCustomer = null,
        private ?RateLimiterFactoryInterface $perClient = null,
    ) {
    }

    public function consume(CustomerInterface $customer): void
    {
        $limits = [];
        if (null !== $this->perCustomer) {
            $limits[] = $this->perCustomer->create((string) ($customer->getId() ?? $customer->getUserIdentifier()))->consume();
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
