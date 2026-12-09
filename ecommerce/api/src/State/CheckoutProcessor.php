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
use Silverback\EcommerceBundle\Checkout\Checkout;
use Silverback\EcommerceBundle\Checkout\CheckoutCustomerResolverInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\CheckoutInput;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<CheckoutInput, Order>
 */
final readonly class CheckoutProcessor implements ProcessorInterface
{
    public function __construct(
        private CheckoutCustomerResolverInterface $customers,
        private Checkout $checkout,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Order
    {
        \assert($data instanceof CheckoutInput && null !== $data->billingAddress);

        $customer = $this->customers->resolve();
        if (null === $customer) {
            throw new AccessDeniedException('Sign in to check out.');
        }

        return $this->checkout->placeOrder($customer, $data->billingAddress, $data->notes);
    }
}
