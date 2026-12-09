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

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Runs a change to orders in one database transaction and dispatches the events it deferred once that commits, so
 * listeners only ever see saved changes and a failing listener cannot undo a payment.
 */
final class OrderTransaction implements ResetInterface
{
    /**
     * @var list<object>
     */
    private array $deferred = [];

    private int $depth = 0;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed
    {
        if ($this->depth > 0) {
            return $work();
        }

        ++$this->depth;
        try {
            $result = $this->entityManager->wrapInTransaction(static fn (): mixed => $work());
        } catch (\Throwable $exception) {
            $this->deferred = [];
            throw $exception;
        } finally {
            --$this->depth;
        }
        $this->dispatchDeferred();

        return $result;
    }

    /**
     * Reloads the order with a row lock held until the transaction ends. Every change to an order's state or payments
     * takes this lock first.
     */
    public function lock(Order $order): void
    {
        if (0 === $this->depth) {
            throw new \LogicException('An order can only be locked inside OrderTransaction::run().');
        }
        $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
    }

    public function defer(object $event): void
    {
        $this->deferred[] = $event;
    }

    public function reset(): void
    {
        $this->deferred = [];
        $this->depth = 0;
    }

    private function dispatchDeferred(): void
    {
        $events = $this->deferred;
        $this->deferred = [];
        foreach ($events as $event) {
            try {
                $this->dispatcher->dispatch($event);
            } catch (\Throwable $exception) {
                $this->logger->critical('A listener failed after an order change was saved.', ['event' => $event::class, 'exception' => $exception]);
            }
        }
    }
}
