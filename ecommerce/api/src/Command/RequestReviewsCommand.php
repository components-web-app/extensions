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
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\ReviewRequestState;
use Silverback\EcommerceBundle\Review\ReviewRequestSenderInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'ecommerce:orders:request-reviews', description: 'Asks customers to review what they bought, once per paid order, after review_requests.delay_days.')]
final readonly class RequestReviewsCommand
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReviewRequestSenderInterface $sender,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(param: 'silverback_ecommerce.review_requests.delay_days')]
        private int $delayDays,
        #[Autowire(param: 'silverback_ecommerce.review_requests.window_days')]
        private int $windowDays,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'The most orders to ask in this run.')] ?int $limit = null): int
    {
        if (!$this->sender->isEnabled()) {
            $io->writeln('Review requests are off.');

            return Command::SUCCESS;
        }
        $due = $this->clock->now()->modify(\sprintf('-%d days', $this->delayDays));
        $oldest = $due->modify(\sprintf('-%d days', $this->windowDays));

        $tooOld = (int) $this->entityManager->createQueryBuilder()
            ->update(Order::class, 'expired')
            ->set('expired.reviewRequestState', ':skipped')
            ->where('expired.reviewRequestState = :pending')
            ->andWhere('expired.state = :paid')
            ->andWhere('expired.paidAt < :oldest')
            ->setParameter('skipped', ReviewRequestState::Skipped)
            ->setParameter('pending', ReviewRequestState::Pending)
            ->setParameter('paid', OrderState::Paid)
            ->setParameter('oldest', $oldest, 'datetime_immutable')
            ->getQuery()
            ->execute();

        /** @var list<Order> $orders */
        $orders = $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.reviewRequestState = :pending')
            ->andWhere('o.state = :paid')
            ->andWhere('o.paidAt <= :due')
            ->orderBy('o.paidAt', 'ASC')
            ->setParameter('pending', ReviewRequestState::Pending)
            ->setParameter('paid', OrderState::Paid)
            ->setParameter('due', $due, 'datetime_immutable')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $sent = 0;
        $failed = 0;
        foreach ($orders as $order) {
            try {
                if ($this->sender->send($order)) {
                    $order->markReviewRequested($this->clock->now());
                    ++$sent;
                } else {
                    $order->skipReviewRequest();
                }
            } catch (\Throwable $exception) {
                ++$failed;
                $this->logger->error(\sprintf('The review request for order %s could not be sent.', $order->getNumber()), ['exception' => $exception]);
            }
            $this->entityManager->flush();
        }

        $io->writeln(\sprintf('Asked for reviews of %d orders.', $sent));
        if ($tooOld > 0) {
            $io->writeln(\sprintf('%d orders were too old to ask.', $tooOld));
        }
        if ($failed > 0) {
            $io->error(\sprintf('%d review requests could not be sent and will be tried again.', $failed));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
