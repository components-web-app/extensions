<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Download;

use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Download\TestDownloadAccess;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class DownloadTest extends FunctionalTestCase
{
    use ClockSensitiveTrait;
    use DownloadTrait;

    public function test_paid_order_creates_download_entitlements_for_each_downloadable_line(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        $abc = self::createDownloadableVariant($client, 'abc-epub', 999, 'ebooks/abc.epub', 'EPUB', 'Atlas of Coastal Birds');
        $course = self::createDownloadableVariant($client, 'course', 500, null, 'Course');
        $order = self::unpaidOrder($client, [$bee, $abc, $course]);
        self::assertSame([], self::downloads($client));

        FakeProvider::answerWith('paid');
        self::pay($client, $order);

        $downloads = self::downloads($client);
        self::assertSame(
            [['abc-epub', 'Atlas of Coastal Birds', 'EPUB', $order['number'], 0], ['bee-pdf', 'The Beekeeping Handbook', 'PDF', $order['number'], 0]],
            array_map(static fn (array $download): array => [$download['sku'], $download['title'], $download['format'], $download['orderNumber'], $download['downloadCount']], $downloads),
        );
        self::assertNotNull($downloads[0]['grantedAt']);
        self::assertStringStartsWith('/downloads/', $downloads[0]['@id']);
        foreach ($downloads as $download) {
            self::assertArrayNotHasKey('filePath', $download);
            self::assertArrayNotHasKey('customer', $download);
        }
        self::assertStringNotContainsString('ebooks/', $client->request('GET', $downloads[0]['@id'], self::CUSTOMER)->getContent());
    }

    public function test_paid_order_creates_entitlements_for_bundle_components(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'a-bee', 1299, 'ebooks/bee.pdf');
        $abc = self::createDownloadableVariant($client, 'b-abc', 2499, 'ebooks/abc.pdf');
        $print = self::createDownloadableVariant($client, 'c-print', 799, null, 'Print');
        $bundle = self::createBundleVariant($client, 'bundle', 3999, [$bee, $abc, $print], 'ebooks/bundle-extras.zip');
        $other = self::createDownloadableVariant($client, 'd-other', 500, 'ebooks/other.pdf');

        $order = self::paidOrder($client, [$bundle, $bee, $other]);

        self::assertSame(
            [['a-bee', $order['number']], ['b-abc', $order['number']], ['bundle', $order['number']], ['d-other', $order['number']]],
            array_map(static fn (array $download): array => [$download['sku'], $download['orderNumber']], self::sortBySku(self::downloads($client))),
        );
    }

    public function test_a_customer_sees_which_components_a_bundle_line_was_sold_with(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'a-bee', 1299, 'ebooks/bee.pdf');
        $abc = self::createDownloadableVariant($client, 'b-abc', 2499, 'ebooks/abc.pdf');
        $bundle = self::createBundleVariant($client, 'bundle', 3999, [$abc, $bee]);

        $order = self::readOrder($client, self::paidOrder($client, [$bundle, $bee])['@id']);

        self::assertSame([['bundle', ['a-bee', 'b-abc']], ['a-bee', []]], array_map(static fn (array $line): array => [$line['sku'], $line['componentSkus']], $order['lines']));
        self::assertArrayNotHasKey('allocations', $order['lines'][0]);
    }

    public function test_several_copies_of_a_variant_grant_one_download(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bee, 3, self::CUSTOMER);
        $order = self::checkout($client)->toArray();
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        self::assertResponseIsSuccessful();
        self::assertSame([['bee-pdf', $order['number']]], array_map(static fn (array $download): array => [$download['sku'], $download['orderNumber']], self::downloads($client)));
    }

    public function test_unpaid_and_cancelled_orders_grant_no_downloads(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $cancelled = self::unpaidOrder($client, [$variant]);
        self::checkout($client);

        self::assertSame('cancelled', self::readOrder($client, $cancelled['@id'])['state']);
        self::assertSame([], self::downloads($client));
    }

    public function test_downloads_lists_only_the_customers_own_entitlements(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        $download = self::downloads($client)[0];

        self::assertSame([], self::downloads($client, self::OTHER_CUSTOMER));
        self::assertSame([], self::downloads($client, self::ADMIN));
        $client->request('GET', '/downloads');
        self::assertResponseStatusCodeSame(401);
        $client->request('GET', $download['@id'], self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $download['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(404);
        self::requestLink($client, $download, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        self::requestLink($client, $download, []);
        self::assertResponseStatusCodeSame(401);
    }

    public function test_order_keeps_a_customers_downloads_of_that_order_only(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 2499, 'ebooks/abc.pdf');
        $first = self::paidOrder($client, [$bee]);
        $second = self::paidOrder($client, [$abc]);
        $others = self::paidOrder($client, [$bee], self::OTHER_CUSTOMER);

        $response = $client->request('GET', '/downloads?order=' . urlencode($second['@id']), self::CUSTOMER);
        self::assertResponseIsSuccessful();
        self::assertSame(['abc-pdf'], array_column($response->toArray()['member'], 'sku'));
        $response = $client->request('GET', '/downloads?order=' . urlencode($first['@id']), self::CUSTOMER);
        self::assertSame(['bee-pdf'], array_column($response->toArray()['member'], 'sku'));
        $response = $client->request('GET', '/downloads?order=' . urlencode($others['@id']), self::CUSTOMER);
        self::assertResponseIsSuccessful();
        self::assertSame([], $response->toArray()['member']);
        $client->request('GET', '/downloads?order=not-an-order', self::CUSTOMER);
        self::assertLessThan(500, $client->getResponse()->getStatusCode());
    }

    public function test_download_link_streams_the_file_as_a_private_attachment(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'private/ebooks/9781912141005-bee-final.pdf', 'PDF', 'The Beekeeping Handbook', '%PDF-1.7 the book');
        self::paidOrder($client, [$variant]);
        $download = self::downloads($client)[0];
        $now = self::mockTime('2026-11-24 10:00:00')->now();

        $response = self::requestLink($client, $download);

        self::assertResponseStatusCodeSame(200);
        $link = $response->toArray();
        self::assertSame($now->modify('+300 seconds')->format(\DATE_ATOM), (new \DateTimeImmutable($link['expiresAt']))->format(\DATE_ATOM));
        self::assertStringStartsWith('http://example.com/downloads/' . basename($download['@id']) . '/file?', $link['url']);
        self::assertStringNotContainsString('9781912141005', $link['url']);
        parse_str((string) parse_url($link['url'], \PHP_URL_QUERY), $query);
        self::assertSame(self::userId('customer'), $query['customer']);
        self::assertSame([['bee-pdf', 'customer']], TestDownloadAccess::checked());

        $client->request('GET', $link['url']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, self::downloads($client)[0]['downloadCount']);

        $file = $client->request('GET', $link['url'], self::CUSTOMER);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('%PDF-1.7 the book', $file->getContent());
        $headers = $file->getHeaders();
        self::assertSame('attachment; filename="The Beekeeping Handbook.pdf"', $headers['content-disposition'][0]);
        self::assertSame('no-store, private', $headers['cache-control'][0]);
        self::assertSame('nosniff', $headers['x-content-type-options'][0]);
        self::assertSame('17', $headers['content-length'][0]);
        self::assertStringNotContainsString('9781912141005', implode("\n", array_merge(...array_values($headers))));

        $client->request('GET', $link['url'], self::CUSTOMER);
        self::assertResponseStatusCodeSame(200);
        $read = self::downloads($client)[0];
        self::assertSame(2, $read['downloadCount']);
        self::assertSame($now->format(\DATE_ATOM), (new \DateTimeImmutable($read['lastDownloadedAt']))->format(\DATE_ATOM));
    }

    public function test_a_title_whose_transliteration_has_a_slash_downloads_and_is_counted_once(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'half-pdf', 499, 'ebooks/half.pdf', 'PDF', 'Half ½ price');
        self::paidOrder($client, [$variant]);

        $file = $client->request('GET', self::linkFor($client, self::downloads($client)[0]), self::CUSTOMER);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('attachment; filename="Half 1 2 price.pdf"; filename*=utf-8\'\'Half%20%C2%BD%20price.pdf', $file->getHeaders()['content-disposition'][0]);
        self::assertSame(1, self::downloads($client)[0]['downloadCount']);
    }

    public function test_download_filename_is_made_safe_from_the_title(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'cbc-pdf', 499, 'ebooks/cbc.PDF', 'PDF', "Café \"Beekeeping\"/Notes\r\n: Volume #1");
        self::paidOrder($client, [$variant]);

        $file = $client->request('GET', self::linkFor($client, self::downloads($client)[0]), self::CUSTOMER);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            'attachment; filename="Cafe Beekeeping Notes Volume #1.pdf"; filename*=utf-8\'\'Caf%C3%A9%20Beekeeping%20Notes%20Volume%20%231.pdf',
            $file->getHeaders()['content-disposition'][0],
        );
    }

    public function test_expired_download_link_is_forbidden(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        self::mockTime('2026-11-24 10:00:00');
        $url = self::linkFor($client, self::downloads($client)[0]);

        self::mockTime('2026-11-24 10:05:00');
        $client->request('GET', $url, self::CUSTOMER);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, self::downloads($client)[0]['downloadCount']);
    }

    public function test_forged_or_unsigned_download_link_is_forbidden(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $other = self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf');
        self::paidOrder($client, [$variant, $other]);
        [$first, $second] = self::downloads($client);
        $url = self::linkFor($client, $first);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        $forgeries = [
            'unsigned' => strtok($url, '?'),
            'tampered signature' => $url . 'x',
            'later expiry' => str_replace('_expires=' . $query['_expires'], '_expires=' . ($query['_expires'] + 3600), $url),
            'another download' => str_replace(basename($first['@id']), basename($second['@id']), $url),
            'another customer' => str_replace('customer=' . $query['customer'], 'customer=' . self::userId('other'), $url),
        ];
        foreach ($forgeries as $label => $forged) {
            $client->request('GET', $forged, self::CUSTOMER);
            self::assertSame(403, $client->getResponse()?->getStatusCode(), $label);
        }
        $client->request('GET', $forgeries['another customer'], self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([0, 0], array_column(self::downloads($client), 'downloadCount'));
    }

    public function test_a_download_link_needs_its_customers_credentials(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        $url = self::linkFor($client, self::downloads($client)[0]);

        $response = $client->request('GET', $url);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Sign in to download this file.', $response->getContent(false));
        $client->request('GET', $url, self::ADMIN);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $url, self::CUSTOMER + self::DETACHED_USER);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, self::downloads($client)[0]['downloadCount']);
    }

    public function test_download_link_used_by_another_signed_in_customer_is_forbidden(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        $url = self::linkFor($client, self::downloads($client)[0]);

        $client->request('GET', $url, self::OTHER_CUSTOMER);

        self::assertResponseStatusCodeSame(403);
    }

    public function test_the_site_can_refuse_a_download_link(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        TestDownloadAccess::refuse('Verify your email address to download your files.');

        $response = self::requestLink($client, self::downloads($client)[0]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Verify your email address to download your files.', $response->toArray(false)['detail']);
    }

    public function test_a_link_refused_by_the_site_is_marked_as_a_download_access_problem(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        $download = self::downloads($client)[0];
        TestDownloadAccess::refuse('Verify your email address to download your files.');

        $refused = self::requestLink($client, $download)->toArray(false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['/errors/download-access', 403, 'Verify your email address to download your files.'], [$refused['type'], $refused['status'], $refused['detail']]);

        $notTheirs = self::requestLink($client, $download, self::OTHER_CUSTOMER)->toArray(false);
        self::assertResponseStatusCodeSame(404);
        self::assertNotSame('/errors/download-access', $notTheirs['type'] ?? null);
    }

    public function test_refund_marks_payment_and_order_refunded_and_revokes_downloads(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $order = self::paidOrder($client, [$variant]);
        $download = self::downloads($client)[0];
        $url = self::linkFor($client, $download);

        self::refund($client, $order);

        self::assertSame('refunded', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([], self::downloads($client));
        $client->request('GET', $download['@id'], self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        self::requestLink($client, $download);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $url, self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_file_missing_from_storage_is_not_found(): void
    {
        $client = static::createClient();
        $variant = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::paidOrder($client, [$variant]);
        $url = self::linkFor($client, self::downloads($client)[0]);
        self::storage()->delete('ebooks/bee.pdf');

        $client->request('GET', $url, self::CUSTOMER);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, self::downloads($client)[0]['downloadCount']);
    }

    private static function userId(string $username): string
    {
        $user = self::entityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
        \assert($user instanceof User);

        return (string) $user->getId();
    }

    /**
     * @param list<array<string, mixed>> $downloads
     *
     * @return list<array<string, mixed>>
     */
    private static function sortBySku(array $downloads): array
    {
        usort($downloads, static fn (array $a, array $b): int => $a['sku'] <=> $b['sku']);

        return $downloads;
    }
}
