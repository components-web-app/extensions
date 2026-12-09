<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Basket;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Model\CustomerInterface;

final readonly class BasketOwner
{
    public function __construct(
        private CurrentCustomer $currentCustomer,
        private BasketToken $token,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function customer(): ?CustomerInterface
    {
        return $this->currentCustomer->get();
    }

    public function currentBasket(): ?Basket
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()->select('basket')->from(Basket::class, 'basket');
        $this->restrict($queryBuilder, 'basket', 'owner');

        return $queryBuilder->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    public function find(mixed $id): ?Basket
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()->select('basket')->from(Basket::class, 'basket')
            ->andWhere('basket.id = :basket_id')->setParameter('basket_id', $id, 'uuid');
        $this->restrict($queryBuilder, 'basket', 'owner');

        return $queryBuilder->getQuery()->getOneOrNullResult();
    }

    public function restrict(QueryBuilder $queryBuilder, string $basketAlias, string $parameterPrefix): void
    {
        $customer = $this->customer();
        if (null !== $customer) {
            $parameter = $parameterPrefix . '_customer';
            $queryBuilder->andWhere(\sprintf('%s.customer = :%s', $basketAlias, $parameter))->setParameter($parameter, $customer);

            return;
        }

        $tokenHash = $this->token->hashFromRequest();
        if (null !== $tokenHash) {
            $parameter = $parameterPrefix . '_token';
            $queryBuilder->andWhere(\sprintf('%s.tokenHash = :%s', $basketAlias, $parameter))->setParameter($parameter, $tokenHash);

            return;
        }

        $queryBuilder->andWhere('1 = 0');
    }
}
