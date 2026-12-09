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

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\ResponseInterface;

class OrderAdminTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function test_admins_list_an_orders_downloads_with_their_use_and_revocation(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        $abc = self::createDownloadableVariant($client, 'abc-epub', 999, 'ebooks/abc.epub', 'EPUB', 'Atlas of Coastal Birds');
        $order = self::paidOrder($client, [$bee, $abc]);
        self::paidOrder($client, [self::createDownloadableVariant($client, 'other-pdf', 500, 'ebooks/other.pdf')], self::OTHER_CUSTOMER);
        $client->request('GET', self::linkFor($client, self::downloads($client)[0]), self::CUSTOMER);

        $downloads = self::orderDownloads($client, $order);

        self::assertSame(['abc-epub', 'bee-pdf'], array_column($downloads, 'sku'));
        self::assertSame(['Atlas of Coastal Birds', 'The Beekeeping Handbook'], array_column($downloads, 'title'));
        self::assertSame(['EPUB', 'PDF'], array_column($downloads, 'format'));
        self::assertSame([$order['number'], $order['number']], array_column($downloads, 'orderNumber'));
        self::assertSame([1, 0], array_column($downloads, 'downloadCount'));
        self::assertNotNull($downloads[0]['lastDownloadedAt']);
        self::assertNull($downloads[1]['lastDownloadedAt']);
        self::assertSame([null, null], array_column($downloads, 'revokedAt'));
        foreach ($downloads as $download) {
            self::assertNotNull($download['grantedAt']);
            self::assertArrayNotHasKey('filePath', $download);
            self::assertArrayNotHasKey('variant', $download);
            self::assertArrayNotHasKey('customer', $download);
            self::assertStringNotContainsString('ebooks/', json_encode($download, \JSON_THROW_ON_ERROR));
        }

        self::refund($client, $order);

        self::assertSame(['abc-epub', 'bee-pdf'], array_column(self::orderDownloads($client, $order), 'sku'));
        self::assertNotContains(null, array_column(self::orderDownloads($client, $order), 'revokedAt'));
    }

    public function test_only_admins_list_an_orders_downloads(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);

        $client->request('GET', $order['@id'] . '/downloads', self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $order['@id'] . '/downloads', self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $order['@id'] . '/downloads');
        self::assertResponseStatusCodeSame(401);
    }

    public function test_admins_resend_a_paid_orders_confirmation_email(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook')]);

        $response = self::adminAction($client, $order, '/confirmation-email');

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($response->toArray()['sent']);
        $emails = self::lastEmails();
        self::assertCount(1, $emails);
        $email = $emails[0];
        \assert($email instanceof Email);
        self::assertSame(['customer@example.com'], array_map(static fn (Address $to): string => $to->getAddress(), $email->getTo()));
        self::assertSame(\sprintf('Your order %s', $order['number']), $email->getSubject());
        self::assertStringContainsString(\sprintf('https://app.example.com/account/orders/%s' . "\n", basename($order['@id'])), (string) $email->getTextBody());
    }

    public function test_only_a_paid_orders_confirmation_email_is_resent(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $unpaid = self::unpaidOrder($client, [$variant], self::OTHER_CUSTOMER);
        $refunded = self::paidOrder($client, [$variant]);
        self::refund($client, $refunded);

        self::adminAction($client, $unpaid, '/confirmation-email');
        self::assertResponseStatusCodeSame(409);
        self::assertCount(0, self::lastEmails());
        self::adminAction($client, $refunded, '/confirmation-email');
        self::assertResponseStatusCodeSame(409);
        self::assertCount(0, self::lastEmails());
    }

    public function test_only_admins_resend_a_confirmation_email(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);

        self::adminAction($client, $order, '/confirmation-email', self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, self::lastEmails());
        self::adminAction($client, $order, '/confirmation-email', self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, self::lastEmails());
    }

    public function test_regrant_adds_only_the_downloads_a_paid_order_is_missing(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 999, null);
        $tide = self::createDownloadableVariant($client, 'tide-pdf', 799, null);
        $bundle = self::createBundleVariant($client, 'bundle', 1999, [$abc, $tide]);
        $order = self::paidOrder($client, [$bee, $bundle]);
        self::assertSame(['bee-pdf'], array_column(self::orderDownloads($client, $order), 'sku'));
        $client->request('GET', self::linkFor($client, self::downloads($client)[0]), self::CUSTOMER);

        self::adminAction($client, $order, '/downloads/regrant');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, $client->getResponse()->toArray()['granted']);

        self::storage()->write('ebooks/abc.pdf', 'abc contents');
        $client->request('PATCH', $abc['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['filePath' => 'ebooks/abc.pdf']]);
        self::assertResponseIsSuccessful();
        self::storage()->write('ebooks/bundle.pdf', 'bundle contents');
        $client->request('PATCH', $bundle['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['filePath' => 'ebooks/bundle.pdf']]);
        self::assertResponseIsSuccessful();

        self::assertSame(2, self::adminAction($client, $order, '/downloads/regrant')->toArray()['granted']);
        self::assertSame(0, self::adminAction($client, $order, '/downloads/regrant')->toArray()['granted']);

        $downloads = self::orderDownloads($client, $order);
        self::assertSame(['abc-pdf', 'bee-pdf', 'bundle'], array_column($downloads, 'sku'));
        self::assertSame([0, 1, 0], array_column($downloads, 'downloadCount'));
        self::assertCount(3, self::downloads($client));
        self::assertCount(3, self::entityManager()->getRepository(DownloadEntitlement::class)->findAll());
    }

    public function test_regrant_is_refused_for_an_order_that_is_not_paid(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $unpaid = self::unpaidOrder($client, [$variant], self::OTHER_CUSTOMER);
        $refunded = self::paidOrder($client, [$variant]);
        self::refund($client, $refunded);

        self::adminAction($client, $unpaid, '/downloads/regrant');
        self::assertResponseStatusCodeSame(409);
        self::adminAction($client, $refunded, '/downloads/regrant');
        self::assertResponseStatusCodeSame(409);

        self::assertCount(1, self::orderDownloads($client, $refunded));
        self::assertSame([], self::orderDownloads($client, $unpaid));
    }

    public function test_only_admins_regrant_downloads(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);

        self::adminAction($client, $order, '/downloads/regrant', self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        self::adminAction($client, $order, '/downloads/regrant', self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return list<array<string, mixed>>
     */
    private static function orderDownloads(Client $client, array $order): array
    {
        $response = $client->request('GET', $order['@id'] . '/downloads', self::ADMIN);
        self::assertResponseStatusCodeSame(200);

        return $response->toArray()['member'];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $auth
     */
    private static function adminAction(Client $client, array $order, string $action, array $auth = self::ADMIN): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . $action, $auth + ['json' => []]);
    }
}
