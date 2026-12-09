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

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Silverback\EcommerceBundle\Model\ReviewStatus;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Only admins see reviews that are not accepted, or that belong to an inactive product.
 */
final readonly class ReviewVisibilityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function restrict(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        if (ProductReview::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $product = $queryNameGenerator->generateJoinAlias('product');
        $status = $queryNameGenerator->generateParameterName('review_status');
        $active = $queryNameGenerator->generateParameterName('review_product_active');
        $queryBuilder
            ->innerJoin(\sprintf('%s.product', $alias), $product)
            ->andWhere(\sprintf('%s.status = :%s', $alias, $status))
            ->andWhere(\sprintf('%s.active = :%s', $product, $active))
            ->setParameter($status, ReviewStatus::Accepted)
            ->setParameter($active, true);
    }
}
