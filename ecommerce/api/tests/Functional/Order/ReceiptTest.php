<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Order;

use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class ReceiptTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function test_receipt_shows_the_seller_vat_lines_totals_and_billing_address(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        $abc = self::createDownloadableVariant($client, 'abc-epub', 999, null, 'EPUB', 'Atlas of Coastal Birds');
        self::postAsAdmin($client, '/coupons', ['code' => 'TENOFF', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bee, 1, self::CUSTOMER);
        self::addLine($client, $basket, $abc, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'TENOFF']]);
        $order = self::checkout($client)->toArray();
        FakeProvider::answerWith('paid');
        self::pay($client, $order);
        $order = self::readOrder($client, $order['@id']);

        $response = $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER);

        self::assertResponseStatusCodeSame(200);
        $receipt = $response->toArray();
        self::assertSame($order['number'], $receipt['number']);
        self::assertSame($order['paidAt'], $receipt['paidAt']);
        self::assertSame('paid', $receipt['state']);
        self::assertNull($receipt['refundedAt']);
        self::assertSame(['name' => 'Test Books Ltd', 'address' => ['1 Test Street', 'London', 'EC1A 1AA', 'United Kingdom'], 'vatNumber' => 'GB123456789'], $receipt['seller']);
        self::assertSame('VAT: zero-rated', $receipt['vatWording']);
        self::assertSame('customer@example.com', $receipt['email']);
        self::assertEquals(self::ADDRESS + ['address2' => null, 'state' => null], $receipt['billingAddress']);
        self::assertSame(
            [
                ['title' => 'The Beekeeping Handbook', 'format' => 'PDF', 'sku' => 'bee-pdf', 'quantity' => 1, 'unitPrice' => 1299, 'subtotal' => 1299, 'discount' => 130, 'total' => 1169, 'vat' => 0],
                ['title' => 'Atlas of Coastal Birds', 'format' => 'EPUB', 'sku' => 'abc-epub', 'quantity' => 1, 'unitPrice' => 999, 'subtotal' => 999, 'discount' => 100, 'total' => 899, 'vat' => 0],
            ],
            $receipt['lines'],
        );
        self::assertSame(['EUR', 2298, 230, 2068, 'TENOFF'], [$receipt['currency'], $receipt['subtotal'], $receipt['discount'], $receipt['total'], $receipt['couponCode']]);
        self::assertEquals([0, 0], [$receipt['vatRate'], $receipt['vat']]);
        self::assertSame(['cardType' => 'Visa', 'lastFourDigits' => '4242'], $receipt['payment']);
        self::assertStringNotContainsString('ebooks/', $response->getContent());
        self::assertStringNotContainsString('fake-tx-', $response->getContent());
    }

    public function test_receipt_is_only_for_paid_or_refunded_orders(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        $cancelled = self::unpaidOrder($client, [$variant]);
        $unpaid = self::checkout($client)->toArray();

        $client->request('GET', $unpaid['@id'] . '/receipt', self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $cancelled['@id'] . '/receipt', self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);

        FakeProvider::answerWith('paid');
        self::pay($client, $unpaid);
        $client->request('GET', $unpaid['@id'] . '/receipt', self::CUSTOMER);
        self::assertResponseStatusCodeSame(200);

        self::refund($client, $unpaid);
        $receipt = $client->request('GET', $unpaid['@id'] . '/receipt', self::CUSTOMER)->toArray();
        self::assertSame(['refunded', self::readOrder($client, $unpaid['@id'])['refundedAt']], [$receipt['state'], $receipt['refundedAt']]);
    }

    public function test_the_receipt_downloads_as_a_pdf_and_a_refund_has_its_own(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);
        $number = $order['number'];
        self::assertSame([], $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER)->toArray()['refunds']);
        $client->request('GET', self::pdf($order, 'refunds/1/receipt'), self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);

        self::refund($client, $order);

        foreach (['receipt' => $number, 'refunds/1/receipt' => $number . '-R1'] as $document => $name) {
            $response = $client->request('GET', self::pdf($order, $document), self::CUSTOMER);
            self::assertResponseStatusCodeSame(200);
            self::assertStringStartsWith('%PDF-', $response->getContent());
            $headers = $response->getHeaders();
            self::assertSame('application/pdf', $headers['content-type'][0]);
            self::assertStringContainsString('no-store', $headers['cache-control'][0]);
            self::assertStringContainsString(\sprintf('attachment; filename=%s.pdf', $name), $headers['content-disposition'][0]);
        }
        $receipt = $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER)->toArray();
        self::assertSame(['http://example.com' . self::pdf($order), 'http://example.com' . self::pdf($order, 'refunds/1/receipt')], [$receipt['pdfUrl'], $receipt['refunds'][0]['pdfUrl']]);
    }

    public function test_the_receipt_keeps_the_details_it_was_issued_with(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);
        $issued = $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER)->toArray();
        $manager = static::getContainer()->get('doctrine')->getManager();
        $stored = $manager->getRepository(Order::class)->findOneBy(['number' => $order['number']]);
        self::assertInstanceOf(Order::class, $stored);
        $customer = $stored->getCustomer()?->getUser();
        self::assertInstanceOf(User::class, $customer);
        $customer->setEmailAddress('renamed@example.com');
        $later = new ReceiptFactory('New Owner Ltd', ['2 New Street'], 'GB999999999', 'VAT: standard rate', 20.0);

        $receipt = $later->create($stored);

        self::assertSame(
            [$issued['seller'], $issued['vatWording'], 0.0, 0, 'customer@example.com', self::ADDRESS['lastName']],
            [$receipt->seller, $receipt->vatWording, $receipt->vatRate, $receipt->vat, $receipt->email, $receipt->billingAddress['lastName']],
        );
    }

    public function test_the_pdfs_are_only_for_the_orders_customer_and_admins_once_paid(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        $unpaid = self::unpaidOrder($client, [$variant]);
        $client->request('GET', self::pdf($unpaid), self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $order = self::paidOrder($client, [$variant]);

        $client->request('GET', self::pdf($order), self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', self::pdf($order));
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', self::pdf($order), self::ADMIN);
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function pdf(array $order, string $document = 'receipt'): string
    {
        return \sprintf('/orders/%s/%s/pdf', basename($order['@id']), $document);
    }

    public function test_receipt_is_readable_only_by_its_customer_and_admins(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);

        $client->request('GET', $order['@id'] . '/receipt', self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $order['@id'] . '/receipt');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $order['@id'] . '/receipt', self::ADMIN);
        self::assertResponseStatusCodeSame(200);
    }
}
