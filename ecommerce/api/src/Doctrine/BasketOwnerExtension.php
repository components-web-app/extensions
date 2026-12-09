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
use Silverback\EcommerceBundle\Basket\BasketOwner;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;

final readonly class BasketOwnerExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private BasketOwner $owner)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restrictToOwner($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restrictToOwner($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function restrictToOwner(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        $alias = $queryBuilder->getRootAliases()[0];

        if (Basket::class === $resourceClass) {
            $this->owner->restrict($queryBuilder, $alias, $queryNameGenerator->generateParameterName('basket_owner'));

            return;
        }

        if (BasketLine::class === $resourceClass) {
            $basket = $queryNameGenerator->generateJoinAlias('basket');
            $queryBuilder->innerJoin(\sprintf('%s.basket', $alias), $basket);
            $this->owner->restrict($queryBuilder, $basket, $queryNameGenerator->generateParameterName('basket_owner'));
        }
    }
}
