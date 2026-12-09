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
use ApiPlatform\State\ProcessorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Silverback\EcommerceBundle\Model\ReviewStatus;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Accepts or rejects a review, whatever its status, unless it already has that status.
 *
 * @implements ProcessorInterface<ProductReview, ProductReview>
 */
final readonly class ModerateReviewProcessor implements ProcessorInterface
{
    public const string STATUS = 'ecommerce_review_status';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProductReview
    {
        $review = $context['read_data'] ?? $data;
        \assert($review instanceof ProductReview);
        $status = $operation->getExtraProperties()[self::STATUS] ?? null;
        \assert($status instanceof ReviewStatus);

        if ($review->getStatus() === $status) {
            throw new ConflictHttpException(\sprintf('This review is already %s.', $status->value));
        }
        $review->setStatus($status);
        $this->entityManager->flush();

        return $review;
    }
}
