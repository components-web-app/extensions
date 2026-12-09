<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Checkout;

use ApiPlatform\Validator\Exception\ValidationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Silverback\EcommerceBundle\Coupon\CouponChecker;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderLine;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Money\LargestRemainder;
use Silverback\EcommerceBundle\Order\OrderNumberGenerator;
use Silverback\EcommerceBundle\Order\OrderTransaction;
use Silverback\EcommerceBundle\Payment\PaymentFinaliser;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final readonly class Checkout
{
    public const string EMPTY_BASKET = 'Your basket is empty.';
    public const string UNAVAILABLE = '%s is no longer available. Remove it from your basket to check out.';
    public const string TOO_MANY = 'You can buy up to %d of %s. Change its quantity in your basket to check out.';
    public const string PAYMENT_IN_PROGRESS = 'A payment for this basket is already in progress.';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CouponChecker $coupons,
        private OrderNumberGenerator $numbers,
        private OrderTransaction $transaction,
        private PaymentFinaliser $finaliser,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Turns the customer's basket into an order awaiting payment, replacing any unpaid order made from it before.
     */
    public function placeOrder(CustomerInterface $customer, BillingAddress $billingAddress, ?string $notes = null): Order
    {
        $outcome = $this->transaction->run(function () use ($customer, $billingAddress, $notes): Order|ConstraintViolationList|string {
            $basket = $this->entityManager->getRepository(Basket::class)->findOneBy(['customer' => $customer]);
            if (null === $basket) {
                return self::violation('lines', self::EMPTY_BASKET);
            }
            $this->entityManager->refresh($basket, LockMode::PESSIMISTIC_WRITE);

            $problems = $this->problemsWithLines($basket);
            if (null !== $problems) {
                return $problems;
            }

            $coupon = $basket->getCoupon();
            if (null !== $coupon) {
                $this->entityManager->refresh($coupon, LockMode::PESSIMISTIC_WRITE);
                $problem = $this->coupons->problemWith($coupon, $basket);
                if (null !== $problem) {
                    return self::violation('couponCode', $problem);
                }
            }

            $previous = $this->unpaidOrders($basket);
            foreach ($previous as $order) {
                if ($this->finaliser->hasPaymentInFlight($order)) {
                    return self::PAYMENT_IN_PROGRESS;
                }
            }
            foreach ($previous as $order) {
                $this->finaliser->cancel($order, OrderCancelledEvent::REPLACED);
            }

            $order = $this->snapshot($customer, $basket, $billingAddress);
            $order->setNotes($notes);
            $this->entityManager->persist($order);
            if (0 === $order->getTotal()) {
                $this->finaliser->markFreeOrderPaid($order);
            }

            return $order;
        });

        if ($outcome instanceof ConstraintViolationList) {
            throw new ValidationException($outcome);
        }
        if (\is_string($outcome)) {
            throw new ConflictHttpException($outcome);
        }

        return $outcome;
    }

    private function problemsWithLines(Basket $basket): ?ConstraintViolationList
    {
        if ($basket->getLines()->isEmpty()) {
            return self::violation('lines', self::EMPTY_BASKET);
        }
        $violations = new ConstraintViolationList();
        foreach ($basket->getLines() as $line) {
            if (true !== $line->getVariant()?->isAvailable()) {
                $message = \sprintf(self::UNAVAILABLE, $line->getTitle() ?? 'An item');
                $violations->add(new ConstraintViolation($message, $message, [], $basket, 'lines', null));
            } elseif ($line->getQuantity() < 1 || $line->getQuantity() > BasketLine::MAX_QUANTITY) {
                $message = \sprintf(self::TOO_MANY, BasketLine::MAX_QUANTITY, $line->getTitle() ?? 'this item');
                $violations->add(new ConstraintViolation($message, $message, [], $basket, 'lines', null));
            }
        }

        return 0 === $violations->count() ? null : $violations;
    }

    /**
     * @return list<Order>
     */
    private function unpaidOrders(Basket $basket): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.basket = :basket')
            ->andWhere('o.state = :awaiting')
            ->setParameter('basket', $basket->getId(), 'uuid')
            ->setParameter('awaiting', OrderState::AwaitingPayment->value)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    private function snapshot(CustomerInterface $customer, Basket $basket, BillingAddress $billingAddress): Order
    {
        $order = new Order($this->numbers->next(), $customer, $basket, $basket->getCurrency(), $billingAddress, $this->clock->now());

        $lines = array_values($basket->getLines()->toArray());
        $coupon = $basket->getCoupon();
        $discounts = array_fill(0, \count($lines), 0);
        if (null !== $coupon) {
            $eligible = array_map(static fn ($line): int => $coupon->appliesTo($line->getVariant()) ? $line->getTotal() : 0, $lines);
            $discounts = LargestRemainder::allocate($coupon->discountFor($basket), $eligible);
            $order->useCoupon($coupon);
        }

        foreach ($lines as $position => $line) {
            $variant = $line->getVariant();
            \assert(null !== $variant);
            $order->addLine(new OrderLine($order, $position, $variant, $line->getQuantity(), $discounts[$position]));
        }

        if ($order->getTotal() !== $basket->getSubtotal() - array_sum($discounts) || $order->getTotal() < 0) {
            throw new \LogicException('The order total does not match the basket.');
        }

        return $order;
    }

    private static function violation(string $path, string $message): ConstraintViolationList
    {
        return new ConstraintViolationList([new ConstraintViolation($message, $message, [], null, $path, null)]);
    }
}
