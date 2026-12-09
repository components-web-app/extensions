<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Checkout\BasketChangeHandler;
use Silverback\EcommerceBundle\Coupon\CouponAttemptLimiter;
use Silverback\EcommerceBundle\Coupon\CouponChecker;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Model\CouponCode;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<CouponCode, Basket>
 */
final readonly class ApplyCouponProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CouponChecker $checker,
        private BasketChangeHandler $changes,
        private CouponAttemptLimiter $limiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Basket
    {
        \assert($data instanceof CouponCode);
        $basket = $context['read_data'] ?? null;
        \assert($basket instanceof Basket);
        $this->limiter->consume($basket);

        $coupon = $this->entityManager->getRepository(Coupon::class)->findOneBy(['code' => Coupon::normaliseCode($data->code)]);
        $problem = null === $coupon ? CouponChecker::NOT_VALID : $this->checker->problemWith($coupon, $basket);
        if (null !== $problem) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation($problem, $problem, [], $data, 'code', $data->code)]));
        }

        $basket->applyCoupon($coupon);
        $this->entityManager->flush();
        $this->changes->basketChanged($basket);

        return $basket;
    }
}
