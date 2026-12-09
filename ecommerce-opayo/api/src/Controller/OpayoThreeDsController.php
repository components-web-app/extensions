<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Controller\PaymentReturnController;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Payment\PaymentReturnResponder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class OpayoThreeDsController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PaymentReturnController $return,
        private PaymentReturnResponder $responder,
    ) {
    }

    public function __invoke(Request $request, string $paymentId): Response
    {
        $payment = Uuid::isValid($paymentId) ? $this->entityManager->find(Payment::class, Uuid::fromString($paymentId)) : null;
        if ($payment instanceof Payment && PaymentStatus::Challenge !== $payment->getStatus() && null === $payment->getChallengedAt()) {
            return $this->responder->text('This payment is not waiting for 3-D Secure.', Response::HTTP_CONFLICT);
        }

        return ($this->return)($request, $paymentId);
    }
}
