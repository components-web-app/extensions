<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Email;

use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class OrderEmailTest extends FunctionalTestCase
{
    use DownloadTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['TEST_APP_ORIGIN']);
        parent::tearDown();
    }

    public function test_paid_order_sends_confirmation_email_with_receipt(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        $order = self::unpaidOrder($client, [$variant]);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        $email = self::onlyEmailTo('customer@example.com');
        self::assertSame(['shop@example.com', 'Test Books'], [$email->getFrom()[0]->getAddress(), $email->getFrom()[0]->getName()]);
        self::assertSame(\sprintf('Your order %s', $order['number']), $email->getSubject());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString($order['number'], $body);
            self::assertStringContainsString('The Beekeeping Handbook', $body);
            self::assertStringContainsString('€12.99', $body);
            self::assertStringContainsString('VAT: zero-rated', $body);
            self::assertStringContainsString(\sprintf('https://app.example.com/account/orders/%s"', basename($order['@id'])), str_replace("\n", '"', $body . "\n"));
            self::assertStringContainsString(\sprintf('https://app.example.com/account/orders/%s/receipt', basename($order['@id'])), $body);
            self::assertStringNotContainsString('ebooks/', $body);
        }
        self::assertStringContainsString('class="header', (string) $email->getHtmlBody());
        self::assertStringContainsString('alt="Test Books"', (string) $email->getHtmlBody());
        self::assertStringContainsString('Download your files', (string) $email->getHtmlBody());
        self::assertStringContainsString('View your order', (string) $email->getHtmlBody());
        self::assertSame([$order['number'] . '.pdf'], self::pdfs($email));
        self::assertSame([], TestLogger::records('critical'));
    }

    public function test_an_order_is_still_paid_when_the_shop_has_no_valid_web_address_and_the_log_says_what_to_set(): void
    {
        $_SERVER['TEST_APP_ORIGIN'] = 'example.com';
        $client = static::createClient();
        $order = self::unpaidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook')]);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        self::assertSame('paid', $client->request('GET', $order['@id'], self::ADMIN)->toArray()['state']);
        self::assertSame([], self::emailsTo('customer@example.com'));
        $record = array_column(TestLogger::records('critical'), 'context', 'message')['The order confirmation email could not be sent.'];
        self::assertInstanceOf(\LogicException::class, $record['exception']);
        self::assertStringContainsString('Set ECOMMERCE_APP_ORIGIN', $record['exception']->getMessage());
    }

    public function test_the_confirmation_email_shows_how_many_copies_of_a_line_were_bought(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook'), 2, self::CUSTOMER);
        self::addLine($client, $basket, self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf', 'PDF', 'Atlas of Coastal Birds'), 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        $email = self::onlyEmailTo('customer@example.com');
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertMatchesRegularExpression('/The Beekeeping Handbook.{0,80}\(PDF\).{0,80}× 2/s', $body);
            self::assertStringContainsString('€25.98', $body);
            self::assertStringNotContainsString('× 1', $body);
        }
    }

    public function test_a_free_order_sends_the_confirmation_email_too(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        self::postAsAdmin($client, '/coupons', ['code' => 'FREE', 'type' => 'percentage', 'value' => 100]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'FREE']]);

        $order = self::checkout($client)->toArray();

        self::assertSame('paid', $order['state']);
        self::assertStringContainsString('The Beekeeping Handbook', (string) self::onlyEmailTo('customer@example.com')->getHtmlBody());
    }

    public function test_admins_are_emailed_about_each_paid_order(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, null, 'PDF', 'The Beekeeping Handbook');
        $order = self::unpaidOrder($client, [$variant]);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        $email = self::onlyEmailTo('orders@example.com');
        self::assertSame(['orders@example.com', 'owner@example.com'], array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo()));
        self::assertSame(\sprintf('New order %s: €12.99', $order['number']), $email->getSubject());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('customer@example.com', $body);
            self::assertStringContainsString('The Beekeeping Handbook', $body);
            self::assertStringContainsString('Ada Lovelace', $body);
            self::assertStringNotContainsString('Notes', $body);
        }
        self::assertMatchesRegularExpression('/ending \d{4}\nCountry: /', (string) $email->getTextBody());
    }

    public function test_the_admin_email_shows_the_customers_notes(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, null, 'PDF', 'The Beekeeping Handbook');
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $order = self::checkout($client, json: ['billingAddress' => self::ADDRESS, 'notes' => "Invoice <ACME> Ltd\nPO 4471"])->toArray();
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        $email = self::onlyEmailTo('orders@example.com');
        self::assertStringContainsString("Notes:\nInvoice <ACME> Ltd\nPO 4471", (string) $email->getTextBody());
        self::assertStringContainsString('Invoice &lt;ACME&gt; Ltd<br', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('Invoice <ACME>', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('PO 4471', (string) self::onlyEmailTo('customer@example.com')->getTextBody());
    }

    public function test_refund_sends_a_refund_confirmation(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        $order = self::paidOrder($client, [$variant]);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);

        self::assertResponseIsSuccessful();
        $email = self::onlyEmailTo('customer@example.com');
        self::assertSame(\sprintf('Your refund for order %s', $order['number']), $email->getSubject());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('€12.99', $body);
            self::assertStringContainsString('The Beekeeping Handbook', $body);
            self::assertStringContainsString('no longer be downloaded', $body);
        }
        self::assertSame([$order['number'] . '-R1.pdf'], self::pdfs($email));
        self::assertCount(1, self::lastEmails());
    }

    public function test_payment_alerts_are_emailed_to_admins(): void
    {
        $client = static::createClient();
        $order = self::unpaidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);
        FakeProvider::answerWith('underpaid');

        self::pay($client, $order);

        self::assertSame([], self::emailsTo('customer@example.com'));
        $email = self::onlyEmailTo('orders@example.com');
        self::assertSame(['orders@example.com', 'owner@example.com'], array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo()));
        self::assertSame(\sprintf('Payment alert for order %s', $order['number']), $email->getSubject());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('amount_mismatch', $body);
            self::assertStringContainsString('fake-tx-', $body);
            self::assertStringContainsString('€12.99', $body);
        }
    }

    /**
     * @return list<?string>
     */
    private static function pdfs(Email $email): array
    {
        $names = [];
        foreach ($email->getAttachments() as $attachment) {
            if ('application/pdf' === $attachment->getContentType()) {
                self::assertStringStartsWith('%PDF-', $attachment->getBody());
                $names[] = $attachment->getFilename();
            }
        }

        return $names;
    }

    private static function onlyEmailTo(string $address): Email
    {
        $emails = self::emailsTo($address);
        self::assertCount(1, $emails, \sprintf('Expected one email to %s.', $address));

        return $emails[0];
    }

    /**
     * @return list<Email>
     */
    private static function emailsTo(string $address): array
    {
        $emails = [];
        foreach (self::lastEmails() as $message) {
            if ($message instanceof Email && \in_array($address, array_map(static fn (Address $to): string => $to->getAddress(), $message->getTo()), true)) {
                $emails[] = $message;
            }
        }

        return $emails;
    }
}
