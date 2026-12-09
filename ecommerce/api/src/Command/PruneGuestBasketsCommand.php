<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Basket\BasketToken;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'ecommerce:baskets:prune', description: 'Deletes guest baskets created more than 30 days ago, when their token cookie has expired.')]
final readonly class PruneGuestBasketsCommand
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $cutoff = $this->clock->now()->modify(\sprintf('-%d days', BasketToken::LIFETIME_DAYS));

        $deleted = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($cutoff): int {
            $stale = $entityManager->createQueryBuilder()
                ->select('stale.id')
                ->from(Basket::class, 'stale')
                ->where('stale.customer IS NULL')
                ->andWhere('stale.createdAt < :cutoff');

            $entityManager->createQueryBuilder()
                ->delete(BasketLine::class, 'line')
                ->where(\sprintf('IDENTITY(line.basket) IN (%s)', $stale->getDQL()))
                ->setParameter('cutoff', $cutoff, 'datetime_immutable')
                ->getQuery()
                ->execute();

            return (int) $entityManager->createQueryBuilder()
                ->delete(Basket::class, 'basket')
                ->where('basket.customer IS NULL')
                ->andWhere('basket.createdAt < :cutoff')
                ->setParameter('cutoff', $cutoff, 'datetime_immutable')
                ->getQuery()
                ->execute();
        });

        $io->writeln(\sprintf('Deleted %d guest %s created more than %d days ago.', $deleted, 1 === $deleted ? 'basket' : 'baskets', BasketToken::LIFETIME_DAYS));

        return Command::SUCCESS;
    }
}
