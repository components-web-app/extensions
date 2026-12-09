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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Silverback\EcommerceBundle\Receipt\ReceiptPdf;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * An order's receipt, or one of its refunds', as a PDF for the order's customer and admins.
 */
final readonly class ReceiptPdfController
{
    public const string ROUTE = 'silverback_ecommerce_receipt_pdf';
    public const string REFUND_ROUTE = 'silverback_ecommerce_refund_receipt_pdf';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
        private ReceiptFactory $receipts,
        private ReceiptPdf $pdf,
    ) {
    }

    public function __invoke(string $id, ?int $refund = null): Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $order = Uuid::isValid($id) ? $this->entityManager->find(Order::class, Uuid::fromString($id)) : null;
        if (!$order instanceof Order || !$this->canRead($order) || !ReceiptFactory::issuedFor($order) || (null !== $refund && $refund > $order->getRefunds()->count())) {
            return new Response('There is no receipt here for your account. Sign in with the account you ordered with.', Response::HTTP_NOT_FOUND, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $receipt = $this->receipts->create($order);

        return new Response($this->pdf->render($receipt, $refund), Response::HTTP_OK, $headers + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, ReceiptPdf::number($receipt, $refund) . '.pdf'),
        ]);
    }

    private function canRead(Order $order): bool
    {
        $user = $this->security->getUser();

        return null !== $user && ($order->getCustomer() === $user || $this->security->isGranted('ROLE_ADMIN'));
    }
}
