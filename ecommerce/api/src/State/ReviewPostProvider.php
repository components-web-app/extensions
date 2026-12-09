<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Silverback\EcommerceBundle\Review\ReviewRateLimiter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * A new review belongs to the signed-in customer, and counts towards their limit before it is validated.
 *
 * @implements ProviderInterface<ProductReview>
 */
final readonly class ReviewPostProvider implements ProviderInterface
{
    public function __construct(
        private CurrentCustomer $currentCustomer,
        private ReviewRateLimiter $limiter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProductReview
    {
        $customer = $this->currentCustomer->get();
        if (null === $customer) {
            throw new AccessDeniedException('Only customers can write reviews.');
        }
        $this->limiter->consume($customer);

        return new ProductReview(author: $customer);
    }
}
