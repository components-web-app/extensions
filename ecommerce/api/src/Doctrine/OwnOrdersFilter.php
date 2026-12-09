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
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * `?mine=true` keeps the requester's own orders only, whatever their roles.
 */
final readonly class OwnOrdersFilter implements FilterInterface
{
    public function __construct(private Security $security)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        if (!$parameter instanceof Parameter || true !== filter_var($parameter->getValue(), \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE)) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $user = $this->security->getUser();
        if (!$user instanceof CustomerInterface) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        $name = $queryNameGenerator->generateParameterName('own_orders_customer');
        $queryBuilder->andWhere(\sprintf('%s.customer = :%s', $alias, $name))->setParameter($name, $user);
    }

    public function getDescription(string $resourceClass): array
    {
        return [];
    }
}
