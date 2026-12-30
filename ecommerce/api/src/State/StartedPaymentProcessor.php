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
use Silverback\EcommerceBundle\Model\PaymentOutcome;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Model\StartedPayment;
use Silverback\EcommerceBundle\Order\OrderTransaction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayAction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Runs once the write has committed: releases the order events it held, then sends a started payment to its gateway,
 * outside any database transaction.
 *
 * @implements ProcessorInterface<mixed, mixed>
 */
#[AsDecorator('api_platform.state_processor.serialize', priority: -100)]
final readonly class StartedPaymentProcessor implements ProcessorInterface
{
    private const array TOP_LEVEL_FIELDS = ['browser'];

    /**
     * @param ProcessorInterface<mixed, mixed> $inner
     */
    public function __construct(
        #[AutowireDecorated]
        private ProcessorInterface $inner,
        private OrderTransaction $transaction,
        private PaymentManager $payments,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $this->transaction->releaseHeld();
        if ($data instanceof StartedPayment) {
            $data = $this->send($data);
        }

        return $this->inner->process($data, $operation, $uriVariables, $context);
    }

    private function send(StartedPayment $started): PaymentOutcome
    {
        $payment = $started->payment;
        $result = $this->payments->send($payment, $started->method, $started->payload, $started->browser, $started->clientIp);

        if (GatewayOutcome::Declined === $result->outcome && [] !== $result->fieldErrors) {
            $violations = new ConstraintViolationList();
            foreach ($result->fieldErrors as $error) {
                $path = \in_array($error['property'], self::TOP_LEVEL_FIELDS, true) ? $error['property'] : 'payload.' . $error['property'];
                $violations->add(new ConstraintViolation($error['message'], $error['message'], [], null, $path, null));
            }
            throw new ValidationException($violations);
        }
        if (GatewayOutcome::Pending === $result->outcome && PaymentStatus::Pending === $payment->getStatus()) {
            throw new HttpException(502, 'The payment could not be confirmed. Check the order before trying again.');
        }

        $inProgress = \in_array($payment->getStatus(), [PaymentStatus::Challenge, PaymentStatus::Pending], true);

        return new PaymentOutcome(
            $payment->getVendorTxCode(),
            $payment->getStatus()->value,
            PaymentStatus::Failed === $payment->getStatus() ? $payment->getStatusDetail() : null,
            $inProgress && null !== $result->action ? self::action($result->action) : null,
        );
    }

    /**
     * @return \ArrayObject<string, mixed>
     */
    private static function action(GatewayAction $action): \ArrayObject
    {
        return new \ArrayObject(['type' => $action->type->value, 'url' => $action->url, 'fields' => new \ArrayObject($action->fields), 'data' => new \ArrayObject($action->data)]);
    }
}
