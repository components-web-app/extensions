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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Exception\RefundNotPossibleException;
use Silverback\EcommerceBundle\Model\RefundInput;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<RefundInput, Order>
 */
final readonly class RefundOrderProcessor implements ProcessorInterface
{
    public function __construct(private PaymentManager $payments)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Order
    {
        \assert($data instanceof RefundInput);
        $order = $context['read_data'] ?? null;
        if (!$order instanceof Order) {
            throw new NotFoundHttpException();
        }

        try {
            $problem = $this->payments->refund($order, $data);
        } catch (RefundNotPossibleException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }
        if (null !== $problem) {
            throw new UnprocessableEntityHttpException($problem);
        }

        return $order;
    }
}
