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
use Silverback\EcommerceBundle\Payment\PaymentManager;

/**
 * @implements ProcessorInterface<Order, Order>
 */
final readonly class MarkOrderPaidProcessor implements ProcessorInterface
{
    public function __construct(private PaymentManager $payments)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Order
    {
        $order = $context['read_data'] ?? $data;
        \assert($order instanceof Order);
        $this->payments->markPaid($order);

        return $order;
    }
}
