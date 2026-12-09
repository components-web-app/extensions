<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Silverback\EcommerceBundle\Payment\PaymentReturnResponder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class PaymentReturnController
{
    public const string ROUTE = 'silverback_ecommerce_payment_return';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PaymentManager $payments,
        private PaymentReturnResponder $responder,
    ) {
    }

    public function __invoke(Request $request, string $paymentId): Response
    {
        $payment = Uuid::isValid($paymentId) ? $this->entityManager->find(Payment::class, Uuid::fromString($paymentId)) : null;
        if (!$payment instanceof Payment) {
            return $this->responder->text('This payment was not found.', Response::HTTP_NOT_FOUND);
        }

        $status = $this->payments->handleReturn($payment, $request);
        if (null === $status) {
            return $this->responder->text('This is not a return for this payment.', Response::HTTP_BAD_REQUEST);
        }

        return $this->responder->respond($payment, $status);
    }
}
