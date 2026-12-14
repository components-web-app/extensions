<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Receipt;

use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\OrderRefundLine;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Model\Receipt;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ReceiptFactory
{
    /**
     * @param list<string> $sellerAddress
     */
    public function __construct(
        #[Autowire(param: 'silverback_ecommerce.receipt.seller_name')]
        private ?string $sellerName,
        #[Autowire(param: 'silverback_ecommerce.receipt.seller_address')]
        private array $sellerAddress,
        #[Autowire(param: 'silverback_ecommerce.receipt.vat_number')]
        private ?string $vatNumber,
        #[Autowire(param: 'silverback_ecommerce.receipt.vat_wording')]
        private ?string $vatWording,
        #[Autowire(param: 'silverback_ecommerce.receipt.vat_rate')]
        private float $vatRate,
    ) {
    }

    public static function issuedFor(Order $order): bool
    {
        return \in_array($order->getState(), [OrderState::Paid, OrderState::Refunded], true);
    }

    /**
     * Keeps today's seller and VAT details with the order its receipt is issued for.
     */
    public function issue(Order $order): void
    {
        $order->recordReceiptDetails($this->details());
    }

    /**
     * @return array{sellerName: ?string, sellerAddress: list<string>, vatNumber: ?string, vatWording: ?string, vatRate: float|int}
     */
    private function details(): array
    {
        return ['sellerName' => $this->sellerName, 'sellerAddress' => array_values($this->sellerAddress), 'vatNumber' => $this->vatNumber, 'vatWording' => $this->vatWording, 'vatRate' => $this->vatRate];
    }

    /**
     * @param (\Closure(OrderRefund): string)|null $refundPdfUrl
     */
    public function create(Order $order, ?string $pdfUrl = null, ?\Closure $refundPdfUrl = null): Receipt
    {
        if (!self::issuedFor($order)) {
            throw new \LogicException('Only a paid or refunded order has a receipt.');
        }

        $details = $order->getReceiptDetails() ?? $this->details();
        $vatRate = (float) $details['vatRate'];
        $lines = [];
        foreach ($order->getLines() as $line) {
            $lines[] = [
                'title' => $line->getTitle(),
                'format' => $line->getFormat(),
                'sku' => $line->getSku(),
                'quantity' => $line->getQuantity(),
                'unitPrice' => $line->getUnitPrice(),
                'subtotal' => $line->getSubtotal(),
                'discount' => $line->getDiscount(),
                'total' => $line->getTotal(),
                'vat' => VatCalculator::included($line->getTotal(), $vatRate),
            ];
        }
        $payment = null;
        foreach ($order->getPayments() as $candidate) {
            if (\in_array($candidate->getStatus(), [PaymentStatus::Succeeded, PaymentStatus::Refunded], true)) {
                $payment = ['cardType' => $candidate->getCardType(), 'lastFourDigits' => $candidate->getLastFourDigits()];
            }
        }

        return new Receipt(
            number: $order->getNumber(),
            state: $order->getState()->value,
            paidAt: $order->getPaidAt(),
            refundedAt: $order->getRefundedAt(),
            seller: ['name' => $details['sellerName'], 'address' => $details['sellerAddress'], 'vatNumber' => $details['vatNumber']],
            vatWording: $details['vatWording'],
            email: $order->getEmail(),
            billingAddress: get_object_vars($order->getBillingAddress()),
            lines: $lines,
            currency: $order->getCurrency(),
            subtotal: $order->getSubtotal(),
            discount: $order->getDiscount(),
            total: $order->getTotal(),
            couponCode: $order->getCouponCode(),
            payment: $payment,
            vatRate: $vatRate,
            vat: array_sum(array_column($lines, 'vat')) + VatCalculator::included($order->getPostage(), $vatRate),
            pdfUrl: $pdfUrl,
            refunds: array_values($order->getRefunds()->map(static function (OrderRefund $refund) use ($vatRate, $refundPdfUrl): array {
                $lines = array_values($refund->getLines()->map(static fn (OrderRefundLine $line): array => [
                    'title' => $line->getTitle(),
                    'format' => $line->getFormat(),
                    'quantity' => $line->getLine()->getQuantity(),
                    'amount' => $line->getAmount(),
                    'vat' => VatCalculator::included($line->getAmount(), $vatRate),
                ])->toArray());

                return [
                    'number' => $refund->getReceiptNumber(),
                    'refundedAt' => $refund->getRefundedAt(),
                    'amount' => $refund->getAmount(),
                    'postage' => $refund->getPostage(),
                    'vat' => array_sum(array_column($lines, 'vat')) + VatCalculator::included($refund->getPostage(), $vatRate),
                    'reason' => $refund->getReason(),
                    'removeDownloads' => $refund->isRemoveDownloads(),
                    'lines' => $lines,
                    'pdfUrl' => null === $refundPdfUrl ? null : $refundPdfUrl($refund),
                ];
            })->toArray()),
            postage: $order->getPostage(),
        );
    }
}
