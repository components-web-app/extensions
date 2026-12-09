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

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use Doctrine\ORM\QueryBuilder;
use Ramsey\Uuid\Uuid;

/**
 * `?product=` keeps one product's reviews, given as the product's IRI or its id.
 */
final readonly class ReviewProductFilter implements FilterInterface
{
    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        $value = $parameter instanceof Parameter ? $parameter->getValue() : null;
        if (!\is_string($value) || '' === $value) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $id = basename(rtrim($value, '/'));
        if (!Uuid::isValid($id)) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        $name = $queryNameGenerator->generateParameterName('review_product');
        $queryBuilder->andWhere(\sprintf('IDENTITY(%s.product) = :%s', $alias, $name))->setParameter($name, Uuid::fromString($id), 'uuid');
    }

    public function getDescription(string $resourceClass): array
    {
        return [];
    }
}
