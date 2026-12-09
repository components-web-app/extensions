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
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\OrderState;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'ecommerce:downloads:grant', description: 'Grants the downloads of paid orders that have none, such as imported orders or ones whose grant failed.')]
final readonly class GrantDownloadsCommand
{
    private const int BATCH = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $doctrine,
        private DownloadEntitlements $entitlements,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $numbers
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The numbers of the orders to grant downloads for.')]
        array $numbers = [],
        #[Option('Grant the downloads of every paid order that has none.')]
        bool $allPaid = false,
    ): int {
        if ([] === $numbers && !$allPaid) {
            $io->error('Give the order numbers, or --all-paid.');

            return Command::INVALID;
        }
        if ([] !== $numbers && $allPaid) {
            $io->error('Give the order numbers or --all-paid, not both.');

            return Command::INVALID;
        }

        $problems = [];
        $ids = $allPaid ? $this->paidOrdersWithoutDownloads() : $this->idsOf($numbers, $problems);
        $granted = 0;
        $orders = 0;
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            foreach ($chunk as $id) {
                $order = $this->entityManager->find(Order::class, $id);
                if (!$order instanceof Order) {
                    continue;
                }
                if (OrderState::Paid !== $order->getState()) {
                    $problems[] = \sprintf('Order %s is %s, not paid.', $order->getNumber(), str_replace('_', ' ', $order->getState()->value));
                    continue;
                }
                try {
                    $count = $this->entitlements->grant($order);
                } catch (\Throwable $exception) {
                    $problems[] = \sprintf('The downloads for order %s could not be granted; see the log.', $order->getNumber());
                    $this->logger->critical('The downloads for a paid order could not be granted.', ['order' => $order->getNumber(), 'exception' => $exception]);
                    $this->doctrine->resetManager();
                    continue;
                }
                $granted += $count;
                $orders += $count > 0 ? 1 : 0;
            }
            $this->entityManager->clear();
        }

        $io->writeln(\sprintf('Granted %d downloads for %d orders.', $granted, $orders));
        if ([] !== $problems) {
            $io->error($problems);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $numbers
     * @param list<string> $problems
     *
     * @return list<mixed>
     */
    private function idsOf(array $numbers, array &$problems): array
    {
        $found = [];
        foreach ($this->entityManager->createQueryBuilder()
            ->select('o.id', 'o.number')
            ->from(Order::class, 'o')
            ->where('o.number IN (:numbers)')
            ->setParameter('numbers', $numbers)
            ->getQuery()
            ->getArrayResult() as $row) {
            $found[(string) $row['number']] = $row['id'];
        }
        $ids = [];
        foreach (array_unique($numbers) as $number) {
            if (isset($found[$number])) {
                $ids[] = $found[$number];
            } else {
                $problems[] = \sprintf('Order %s was not found.', $number);
            }
        }

        return $ids;
    }

    /**
     * @return list<mixed>
     */
    private function paidOrdersWithoutDownloads(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('o.id')
            ->from(Order::class, 'o')
            ->where('o.state = :paid')
            ->andWhere(\sprintf('NOT EXISTS (SELECT entitlement.id FROM %s entitlement WHERE entitlement.order = o)', DownloadEntitlement::class))
            ->orderBy('o.createdAt', 'ASC')
            ->setParameter('paid', OrderState::Paid->value)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
