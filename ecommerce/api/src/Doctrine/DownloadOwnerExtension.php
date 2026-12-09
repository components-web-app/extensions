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
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * A customer sees only their own downloads that have not been revoked. Admins are no exception, except in the list of an
 * order's downloads, which only admins read and which includes revoked ones.
 */
final readonly class DownloadOwnerExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(
        private Security $security,
        private CurrentCustomer $customers,
    ) {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (DownloadEntitlement::ORDER_DOWNLOADS === $operation?->getName() && $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function restrict(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        if (DownloadEntitlement::class !== $resourceClass) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $customer = $this->customers->find();
        if (null === $customer) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        $parameter = $queryNameGenerator->generateParameterName('download_customer');
        $queryBuilder
            ->andWhere(\sprintf('%s.customer = :%s', $alias, $parameter))
            ->andWhere(\sprintf('%s.revokedAt IS NULL', $alias))
            ->setParameter($parameter, $customer);
    }
}
