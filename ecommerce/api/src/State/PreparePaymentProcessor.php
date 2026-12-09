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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\PreparedPayment;
use Silverback\EcommerceBundle\Model\PreparePaymentInput;
use Silverback\EcommerceBundle\Payment\Gateway\PrepareContext;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Silverback\EcommerceBundle\Payment\PaymentMethods;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<PreparePaymentInput, PreparedPayment>
 */
final readonly class PreparePaymentProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private PaymentManager $payments,
        private PaymentMethods $methods,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PreparedPayment
    {
        \assert($data instanceof PreparePaymentInput);
        $order = $context['read_data'] ?? null;
        if (!$order instanceof Order || !$order->belongsTo($this->security->getUser())) {
            throw new NotFoundHttpException('Not Found');
        }
        $method = $this->methods->enabled($data->method);
        try {
            $clientData = null === $method ? null : $this->payments->prepare($order, $method, new PrepareContext($data->domain));
        } catch (UnprocessableEntityHttpException) {
            $clientData = null;
        }
        if (null === $method || null === $clientData) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation(PaymentManager::METHOD_UNAVAILABLE, PaymentManager::METHOD_UNAVAILABLE, [], $data, 'method', $data->method)]));
        }

        return new PreparedPayment($method->getCode(), new \ArrayObject($clientData->data));
    }
}
