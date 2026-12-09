<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Silverback\EcommerceBundle\Entity\AbstractProduct;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Silverback\EcommerceBundle\Model\ReviewStatus;

/**
 * Keeps each product's average rating and review count in step with its accepted reviews, in the same flush as the
 * reviews change, so the product's own cache entries are purged with it. Runs before API Platform's HTTP cache listener.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 100)]
final class ProductRatingListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $manager = $args->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();

        /** @var array<int, array{AbstractProduct, array<string, ?int>}> $changes by product, each changed review's accepted rating, or null when it no longer counts */
        $changes = [];
        $removals = $unitOfWork->getScheduledEntityDeletions();
        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates(), ...$removals] as $entity) {
            $product = $entity instanceof ProductReview ? $entity->getProduct() : null;
            if (null === $product) {
                continue;
            }
            $counted = $entity->isAccepted() && !\in_array($entity, $removals, true);
            $changes[spl_object_id($product)] ??= [$product, []];
            $changes[spl_object_id($product)][1][(string) $entity->getId()] = $counted ? $entity->getRating() : null;
        }

        foreach ($changes as [$product, $reviews]) {
            if ($unitOfWork->isScheduledForDelete($product)) {
                continue;
            }
            $ratings = array_filter(array_replace($this->storedRatings($manager, $product), $reviews), static fn (?int $rating): bool => null !== $rating);
            $count = \count($ratings);
            $product->updateRating(0 === $count ? 0.0 : round(array_sum($ratings) / $count, 2), $count);
            if (!$unitOfWork->isScheduledForInsert($product)) {
                $unitOfWork->recomputeSingleEntityChangeSet($manager->getClassMetadata($product::class), $product);
            }
        }
    }

    /**
     * @return array<string, int> by review id
     */
    private function storedRatings(EntityManagerInterface $manager, AbstractProduct $product): array
    {
        if (null === $product->getId() || $manager->getUnitOfWork()->isScheduledForInsert($product)) {
            return [];
        }
        $rows = $manager->createQueryBuilder()
            ->select('review.id AS id', 'review.rating AS rating')
            ->from(ProductReview::class, 'review')
            ->where('review.product = :product')
            ->andWhere('review.status = :accepted')
            ->setParameter('product', $product->getId(), 'uuid')
            ->setParameter('accepted', ReviewStatus::Accepted)
            ->getQuery()
            ->getScalarResult();
        $ratings = [];
        foreach ($rows as $row) {
            $ratings[(string) $row['id']] = (int) $row['rating'];
        }

        return $ratings;
    }
}
