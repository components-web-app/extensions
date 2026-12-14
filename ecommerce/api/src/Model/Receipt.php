<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * A paid or refunded order as a VAT receipt. The receipt number is the order number.
 */
final readonly class Receipt
{
    /**
     * @param array{name: ?string, address: list<string>, vatNumber: ?string}                                                                                                                                                                                     $seller
     * @param array<string, ?string>                                                                                                                                                                                                                              $billingAddress
     * @param list<array{title: string, format: string, sku: string, quantity: int, unitPrice: int, subtotal: int, discount: int, total: int, vat: int}>                                                                                                          $lines
     * @param array{cardType: ?string, lastFourDigits: ?string}|null                                                                                                                                                                                              $payment
     * @param list<array{number: string, refundedAt: \DateTimeImmutable, amount: int, postage?: int, vat: int, reason: ?string, removeDownloads: bool, lines: list<array{title: string, format: string, quantity: int, amount: int, vat: int}>, pdfUrl: ?string}> $refunds
     */
    public function __construct(
        #[Groups(['receipt:read'])]
        public string $number,
        #[Groups(['receipt:read'])]
        public string $state,
        #[Groups(['receipt:read'])]
        public ?\DateTimeImmutable $paidAt,
        #[Groups(['receipt:read'])]
        public ?\DateTimeImmutable $refundedAt,
        #[Groups(['receipt:read'])]
        public array $seller,
        #[Groups(['receipt:read'])]
        public ?string $vatWording,
        #[Groups(['receipt:read'])]
        public ?string $email,
        #[Groups(['receipt:read'])]
        public array $billingAddress,
        #[Groups(['receipt:read'])]
        public array $lines,
        #[Groups(['receipt:read'])]
        public string $currency,
        #[Groups(['receipt:read'])]
        public int $subtotal,
        #[Groups(['receipt:read'])]
        public int $discount,
        #[Groups(['receipt:read'])]
        public int $total,
        #[Groups(['receipt:read'])]
        public ?string $couponCode,
        #[Groups(['receipt:read'])]
        public ?array $payment,
        #[Groups(['receipt:read'])]
        public float $vatRate,
        #[Groups(['receipt:read'])]
        public int $vat,
        #[Groups(['receipt:read'])]
        public ?string $pdfUrl = null,
        #[Groups(['receipt:read'])]
        public array $refunds = [],
        #[Groups(['receipt:read'])]
        public int $postage = 0,
    ) {
    }
}
