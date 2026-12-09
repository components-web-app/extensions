<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Coupon;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\Model\OrderState;

/**
 * A coupon is reserved by an order awaiting payment and used by a paid or refunded one. Cancelling an unpaid order
 * releases its reservation.
 */
final readonly class OrderCouponUsage implements CouponUsageInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function countUses(Coupon $coupon, ?Basket $ignoring = null): int
    {
        return $this->count($coupon, null, $ignoring);
    }

    public function countUsesBy(Coupon $coupon, CustomerInterface $customer, ?Basket $ignoring = null): int
    {
        return $this->count($coupon, $customer, $ignoring);
    }

    private function count(Coupon $coupon, ?CustomerInterface $customer, ?Basket $ignoring): int
    {
        if (null === $coupon->getId()) {
            return 0;
        }

        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('COUNT(o.id)')
            ->from(Order::class, 'o')
            ->where('o.coupon = :coupon')
            ->andWhere('o.state IN (:states)')
            ->setParameter('coupon', $coupon->getId(), 'uuid')
            ->setParameter('states', array_map(static fn (OrderState $state): string => $state->value, OrderState::holdingCouponUses()), ArrayParameterType::STRING);
        if (null !== $customer) {
            $queryBuilder->andWhere('o.customer = :customer')->setParameter('customer', $customer);
        }
        if (null !== $ignoring?->getId()) {
            $queryBuilder
                ->andWhere('(o.basket IS NULL OR o.basket <> :basket OR o.state <> :awaiting)')
                ->setParameter('basket', $ignoring->getId(), 'uuid')
                ->setParameter('awaiting', OrderState::AwaitingPayment->value);
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }
}
