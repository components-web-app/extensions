<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;

final readonly class PaymentMethods
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function enabled(string $code): ?PaymentMethod
    {
        $method = $this->entityManager->getRepository(PaymentMethod::class)->findOneBy(['code' => $code, 'enabled' => true]);

        return $method instanceof PaymentMethod ? $method : null;
    }

    public function firstEnabled(PaymentMethodKind $kind): ?PaymentMethod
    {
        $method = $this->entityManager->getRepository(PaymentMethod::class)->findOneBy(['kind' => $kind, 'enabled' => true], ['position' => 'ASC', 'code' => 'ASC']);

        return $method instanceof PaymentMethod ? $method : null;
    }

    public function of(Payment $payment): ?PaymentMethod
    {
        if (null !== $payment->getPaymentMethod()) {
            return $payment->getPaymentMethod();
        }
        $method = $this->entityManager->getRepository(PaymentMethod::class)->findOneBy(['gatewayFactory' => $payment->getGateway()], ['position' => 'ASC', 'code' => 'ASC']);

        return $method instanceof PaymentMethod ? $method : null;
    }

    public function countPayments(PaymentMethod $method): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(payment.id)')
            ->from(Payment::class, 'payment')
            ->where('payment.paymentMethod = :method')
            ->setParameter('method', $method)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
