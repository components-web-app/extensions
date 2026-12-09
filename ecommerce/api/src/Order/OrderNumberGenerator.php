<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Order;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Silverback\EcommerceBundle\Entity\OrderSequence;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class OrderNumberGenerator
{
    private const int DIGITS = 6;

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'silverback_ecommerce.order_number_prefix')]
        private string $prefix,
    ) {
    }

    /**
     * Must run inside the transaction that saves the order, which holds the sequence's row lock until it commits.
     */
    public function next(): string
    {
        $sequence = $this->lockedSequence() ?? $this->createSequence();

        return $this->prefix . str_pad((string) $sequence->next(), self::DIGITS, '0', \STR_PAD_LEFT);
    }

    private function lockedSequence(): ?OrderSequence
    {
        $sequence = $this->entityManager->createQueryBuilder()
            ->select('sequence')
            ->from(OrderSequence::class, 'sequence')
            ->where('sequence.name = :name')
            ->setParameter('name', OrderSequence::ORDERS)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $sequence instanceof OrderSequence ? $sequence : null;
    }

    /**
     * Another checkout may create the sequence at the same time. Its insert wins, and this one waits for it to commit
     * and then takes the next number.
     */
    private function createSequence(): OrderSequence
    {
        $metadata = $this->entityManager->getClassMetadata(OrderSequence::class);
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->insert($metadata->getTableName(), [
                $metadata->getColumnName('name') => OrderSequence::ORDERS,
                $metadata->getColumnName('last') => 0,
            ]);
            $connection->commit();
        } catch (UniqueConstraintViolationException) {
            $connection->rollBack();
        }

        return $this->lockedSequence() ?? throw new \LogicException('The order number sequence could not be created.');
    }
}
