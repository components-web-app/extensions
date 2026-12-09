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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\DownloadsGranted;
use Silverback\EcommerceBundle\Model\OrderState;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @implements ProcessorInterface<Order, DownloadsGranted>
 */
final readonly class RegrantDownloadsProcessor implements ProcessorInterface
{
    public function __construct(private DownloadEntitlements $entitlements)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DownloadsGranted
    {
        $order = $context['read_data'] ?? $data;
        \assert($order instanceof Order);

        if (OrderState::Paid !== $order->getState()) {
            throw new ConflictHttpException('Only a paid order\'s downloads can be granted.');
        }
        if (null === $order->getCustomer()) {
            throw new ConflictHttpException('The order has no customer to grant downloads to.');
        }

        try {
            return new DownloadsGranted($this->entitlements->grantMissing($order));
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('The downloads were being granted by another request. Try again.');
        }
    }
}
