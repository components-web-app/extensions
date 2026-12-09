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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Idempotency\IdempotencyListener;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'ecommerce:payments:reconcile', description: 'Asks the gateway about payments left in progress, abandons stale ones and cancels unpaid orders that have expired.')]
final readonly class ReconcilePaymentsCommand
{
    private const int BATCH = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $doctrine,
        private LoggerInterface $logger,
        private PaymentManager $payments,
        private IdempotencyListener $idempotency,
        private ClockInterface $clock,
        #[Autowire(param: 'silverback_ecommerce.payment.reconcile_after')]
        private int $reconcileAfter,
        #[Autowire(param: 'silverback_ecommerce.payment.abandon_after')]
        private int $abandonAfter,
        #[Autowire(param: 'silverback_ecommerce.order.unpaid_lifetime')]
        private int $unpaidLifetime,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = $this->clock->now();
        $abandonBefore = $now->modify(\sprintf('-%d seconds', $this->abandonAfter));

        $settled = 0;
        $abandoned = 0;
        $errors = 0;
        foreach ($this->stalePayments($now->modify(\sprintf('-%d seconds', $this->reconcileAfter))) as $payment) {
            $id = (string) $payment->getId();
            try {
                $status = $this->payments->reconcile($payment, $abandonBefore);
            } catch (\Throwable $exception) {
                $this->failed('payment', $id, $exception, $errors);
                continue;
            }
            if (PaymentStatus::Abandoned === $status) {
                ++$abandoned;
            } elseif (!$status->isInFlight()) {
                ++$settled;
            }
        }

        $cancelled = 0;
        $createdBefore = $now->modify(\sprintf('-%d seconds', $this->unpaidLifetime));
        foreach ($this->expiredOrders($createdBefore) as $order) {
            $id = $order->getNumber();
            try {
                if ($this->payments->expire($order, $createdBefore)) {
                    ++$cancelled;
                }
            } catch (\Throwable $exception) {
                $this->failed('order', $id, $exception, $errors);
            }
        }

        $pruned = $this->idempotency->prune();

        $io->writeln(\sprintf('Settled %d payments, abandoned %d, cancelled %d expired orders and removed %d idempotency keys.', $settled, $abandoned, $cancelled, $pruned));
        if ($errors > 0) {
            $io->error(\sprintf('%d could not be reconciled; see the log.', $errors));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function failed(string $kind, string $id, \Throwable $exception, int &$errors): void
    {
        ++$errors;
        $this->logger->critical(\sprintf('The %s could not be reconciled.', $kind), [$kind => $id, 'exception' => $exception]);
        $this->doctrine->resetManager();
    }

    /**
     * @return iterable<Payment>
     */
    private function stalePayments(\DateTimeImmutable $requestedBefore): iterable
    {
        $ids = $this->entityManager->createQueryBuilder()
            ->select('payment.id')
            ->from(Payment::class, 'payment')
            ->where('payment.status IN (:statuses)')
            ->andWhere('payment.requestedAt < :requested_before')
            ->orderBy('payment.requestedAt', 'ASC')
            ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::inFlight()), ArrayParameterType::STRING)
            ->setParameter('requested_before', $requestedBefore, 'datetime_immutable')
            ->getQuery()
            ->getSingleColumnResult();

        yield from $this->each(Payment::class, $ids);
    }

    /**
     * @return iterable<Order>
     */
    private function expiredOrders(\DateTimeImmutable $createdBefore): iterable
    {
        $ids = $this->entityManager->createQueryBuilder()
            ->select('o.id')
            ->from(Order::class, 'o')
            ->where('o.state = :awaiting')
            ->andWhere('o.createdAt < :created_before')
            ->orderBy('o.createdAt', 'ASC')
            ->setParameter('awaiting', OrderState::AwaitingPayment->value)
            ->setParameter('created_before', $createdBefore, 'datetime_immutable')
            ->getQuery()
            ->getSingleColumnResult();

        yield from $this->each(Order::class, $ids);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param list<mixed>     $ids
     *
     * @return iterable<T>
     */
    private function each(string $class, array $ids): iterable
    {
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            foreach ($chunk as $id) {
                $entity = $this->entityManager->find($class, $id);
                if (null !== $entity) {
                    yield $entity;
                }
            }
            $this->entityManager->clear();
        }
    }
}
