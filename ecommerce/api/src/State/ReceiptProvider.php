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
use ApiPlatform\State\ProviderInterface;
use Silverback\EcommerceBundle\Controller\ReceiptPdfController;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Model\Receipt;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Loads the order as GET /orders/{id} does, so only its customer and admins see the receipt.
 *
 * @implements ProviderInterface<Receipt>
 */
final readonly class ReceiptProvider implements ProviderInterface
{
    /**
     * @param ProviderInterface<object> $orders
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.item_provider')]
        private ProviderInterface $orders,
        private ReceiptFactory $receipts,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Receipt
    {
        $order = $this->orders->provide($operation, $uriVariables, $context);
        if (!$order instanceof Order || !ReceiptFactory::issuedFor($order)) {
            return null;
        }

        return $this->receipts->create(
            $order,
            $this->urlGenerator->generate(ReceiptPdfController::ROUTE, ['id' => (string) $order->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            fn (OrderRefund $refund): string => $this->urlGenerator->generate(ReceiptPdfController::REFUND_ROUTE, ['id' => (string) $order->getId(), 'refund' => $refund->getNumber()], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }
}
