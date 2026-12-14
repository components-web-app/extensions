<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Receipt;

use Silverback\EcommerceBundle\Model\Receipt;
use Silverback\EcommerceBundle\Receipt\ReceiptPdf;
use Silverback\EcommerceBundle\Receipt\VatCalculator;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ReceiptDocumentTest extends FunctionalTestCase
{
    public function test_a_vat_receipt_shows_the_parties_the_lines_before_vat_the_rate_and_the_totals(): void
    {
        $text = self::text(self::receipt(), null);

        foreach (['VAT receipt', 'TEST-000001', '20 November 2026', 'Test Books Ltd', '1 Test Street', 'GB123456789', 'Ada Lovelace', 'United Kingdom', 'The Beekeeping Handbook', 'PDF', '€12.99', '0%', 'Total before VAT', 'Total VAT €0.00', 'Total paid €11.99', 'Discount (SPRING)', 'Visa ending 0006', 'VAT: zero-rated'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsStringIgnoringCase('refund', $text);
    }

    public function test_the_original_receipt_stays_as_issued_after_a_refund_whose_receipt_names_it(): void
    {
        $receipt = self::receipt(refundedAt: new \DateTimeImmutable('2026-12-08 10:00:00'));

        self::assertSame(self::text(self::receipt(), null), self::text($receipt, null));
        $refund = self::text($receipt, 1);
        foreach (['VAT refund receipt', 'TEST-000001-R1', '8 December 2026', 'Original receipt TEST-000001', 'Total VAT refunded €0.00', 'Total refunded €11.99'] as $expected) {
            self::assertStringContainsString($expected, $refund);
        }
    }

    public function test_postage_is_its_own_line_on_the_receipt_and_its_refund_receipt_only_when_charged(): void
    {
        self::assertStringNotContainsString('Postage', self::text(self::receipt(), null));

        $receipt = self::receipt(refundedAt: new \DateTimeImmutable('2026-12-08 10:00:00'), postage: 350);

        self::assertStringContainsString('Postage 0% €3.50', self::text($receipt, null));
        self::assertStringContainsString('Total paid €15.49', self::text($receipt, null));
        self::assertStringContainsString('Postage 0% €3.50', self::text($receipt, 1));
        self::assertStringContainsString('Total refunded €15.49', self::text($receipt, 1));
        self::assertStringContainsString('Postage €3.50', self::text(self::receipt(vatNumber: null, postage: 350), null));
    }

    public function test_a_shop_without_a_vat_number_issues_a_plain_receipt(): void
    {
        self::assertStringNotContainsString('VAT', self::text(self::receipt(vatNumber: null), null));
    }

    public function test_vat_is_taken_out_of_prices_that_include_it(): void
    {
        self::assertSame([0, 200, 217], [VatCalculator::included(1299, 0.0), VatCalculator::included(1200, 20.0), VatCalculator::included(1299, 20.0)]);
    }

    private static function text(Receipt $receipt, ?int $refund): string
    {
        $pdf = static::getContainer()->get(ReceiptPdf::class);
        \assert($pdf instanceof ReceiptPdf);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<style>.*?</style>#s', '', $pdf->html($receipt, $refund))))));
    }

    private static function receipt(?\DateTimeImmutable $refundedAt = null, ?string $vatNumber = 'GB123456789', int $postage = 0): Receipt
    {
        return new Receipt(
            number: 'TEST-000001',
            state: null === $refundedAt ? 'paid' : 'refunded',
            paidAt: new \DateTimeImmutable('2026-11-20 12:00:00'),
            refundedAt: $refundedAt,
            seller: ['name' => 'Test Books Ltd', 'address' => ['1 Test Street', 'London'], 'vatNumber' => $vatNumber],
            vatWording: null === $vatNumber ? null : 'VAT: zero-rated',
            email: 'customer@example.com',
            billingAddress: ['firstName' => 'Ada', 'lastName' => 'Lovelace', 'address1' => '1 St James’s Square', 'address2' => null, 'city' => 'London', 'postalCode' => 'SW1Y 4JU', 'country' => 'GB', 'state' => null],
            lines: [['title' => 'The Beekeeping Handbook', 'format' => 'PDF', 'sku' => 'bee-pdf', 'quantity' => 1, 'unitPrice' => 1299, 'subtotal' => 1299, 'discount' => 100, 'total' => 1199, 'vat' => 0]],
            currency: 'EUR',
            subtotal: 1299,
            discount: 100,
            total: 1199 + $postage,
            couponCode: 'SPRING',
            payment: ['cardType' => 'Visa', 'lastFourDigits' => '0006'],
            vatRate: 0.0,
            vat: 0,
            refunds: null === $refundedAt ? [] : [['number' => 'TEST-000001-R1', 'refundedAt' => $refundedAt, 'amount' => 1199 + $postage, 'postage' => $postage, 'vat' => 0, 'reason' => null, 'removeDownloads' => true, 'lines' => [['title' => 'The Beekeeping Handbook', 'format' => 'PDF', 'quantity' => 1, 'amount' => 1199, 'vat' => 0]], 'pdfUrl' => null]],
            postage: $postage,
        );
    }
}
