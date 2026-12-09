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
use Silverback\EcommerceBundle\Email\OrderMailer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\EmailSent;
use Silverback\EcommerceBundle\Model\OrderState;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @implements ProcessorInterface<Order, EmailSent>
 */
final readonly class ResendOrderConfirmationProcessor implements ProcessorInterface
{
    public function __construct(
        private OrderMailer $mailer,
        #[Autowire(param: 'silverback_ecommerce.emails.enabled')]
        private bool $enabled,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): EmailSent
    {
        $order = $context['read_data'] ?? $data;
        \assert($order instanceof Order);

        if (!$this->enabled) {
            throw new ConflictHttpException('The order emails are turned off.');
        }
        if (OrderState::Paid !== $order->getState()) {
            throw new ConflictHttpException('Only a paid order\'s confirmation can be sent again.');
        }
        if (null === $order->getEmail()) {
            throw new ConflictHttpException('The order has no email address.');
        }

        try {
            $this->mailer->sendOrderConfirmation($order);
        } catch (TransportExceptionInterface) {
            throw new HttpException(502, 'The email could not be sent.');
        }

        return new EmailSent(true);
    }
}
