<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Review;

use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Model\ReviewStatus;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ProductReviewAccessTest extends FunctionalTestCase
{
    use ReviewTrait;

    public function test_anyone_reads_a_products_accepted_reviews_newest_first(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $other = self::createProduct($client, 'another-book');
        self::storeReview($product, 4, ReviewStatus::Accepted, '2026-01-01', title: 'older');
        self::storeReview($product, 5, ReviewStatus::Accepted, '2026-03-01', title: 'newer');
        self::storeReview($product, 1, ReviewStatus::New, '2026-04-01', title: 'waiting');
        self::storeReview($product, 1, ReviewStatus::Rejected, '2026-04-02', title: 'rejected');
        self::storeReview($other, 3, ReviewStatus::Accepted, '2026-05-01', title: 'other book');

        foreach ([[], self::CUSTOMER] as $auth) {
            $collection = $client->request('GET', '/product_reviews?product=' . rawurlencode($product['@id']), $auth)->toArray();
            self::assertResponseIsSuccessful();
            self::assertSame(['newer', 'older'], array_column($collection['member'], 'title'));
            self::assertSame(2, $collection['totalItems']);
        }
        self::assertSame(['other book', 'newer', 'older'], array_column($client->request('GET', '/product_reviews')->toArray()['member'], 'title'));
    }

    public function test_the_product_filter_takes_an_id_too(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 4);

        self::assertCount(1, $client->request('GET', '/product_reviews?product=' . basename($product['@id']))->toArray()['member']);
    }

    public function test_reviews_are_paginated_ten_at_a_time(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        for ($day = 1; $day <= 12; ++$day) {
            self::storeReview($product, 5, ReviewStatus::Accepted, \sprintf('2026-01-%02d', $day), title: 'day ' . $day);
        }

        $first = $client->request('GET', '/product_reviews?product=' . rawurlencode($product['@id']))->toArray();
        self::assertCount(10, $first['member']);
        self::assertSame('day 12', $first['member'][0]['title']);
        self::assertSame(12, $first['totalItems']);
        self::assertArrayHasKey('next', $first['view']);

        $second = $client->request('GET', $first['view']['next'])->toArray();
        self::assertSame(['day 2', 'day 1'], array_column($second['member'], 'title'));
    }

    public function test_an_admin_list_chooses_its_page_size_and_learns_the_filters_it_can_offer(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        for ($day = 1; $day <= 12; ++$day) {
            self::storeReview($product, 5, ReviewStatus::New, \sprintf('2026-01-%02d', $day));
        }

        $collection = $client->request('GET', '/product_reviews?status=new&perPage=20', self::ADMIN)->toArray();
        self::assertCount(12, $collection['member']);
        $variables = array_column($collection['search']['mapping'], 'variable');
        foreach (['status', 'order[createdAt]', 'order[rating]'] as $variable) {
            self::assertContains($variable, $variables);
        }
    }

    public function test_reviews_sort_by_date_or_rating(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 3, ReviewStatus::Accepted, '2026-01-01', title: 'first');
        self::storeReview($product, 5, ReviewStatus::Accepted, '2026-01-02', title: 'second');
        self::storeReview($product, 1, ReviewStatus::Accepted, '2026-01-03', title: 'third');

        $titles = static fn (string $query): array => array_column($client->request('GET', '/product_reviews?' . $query, self::ADMIN)->toArray()['member'], 'title');
        self::assertSame(['first', 'second', 'third'], $titles('order[createdAt]=asc'));
        self::assertSame(['third', 'second', 'first'], $titles('order[createdAt]=desc'));
        self::assertSame(['third', 'first', 'second'], $titles('order[rating]=asc'));
        self::assertSame(['second', 'first', 'third'], $titles('order[rating]=desc'));

        $client->request('GET', '/product_reviews?order[rating]=sideways', self::ADMIN);
        self::assertResponseStatusCodeSame(422);
    }

    public function test_search_matches_part_of_the_title_comment_or_authors_name_whatever_the_case(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::writeReview($client, $product, self::CUSTOMER, ['title' => 'Lovely maps', 'comment' => 'Plain text.', 'authorName' => 'Ada']);
        self::writeReview($client, $product, self::OTHER_CUSTOMER, ['title' => 'Too short', 'comment' => 'I wanted more MAPS.', 'authorName' => 'Grace']);

        $titles = static function (string $search, array $auth) use ($client): array {
            $found = array_column($client->request('GET', '/product_reviews?search=' . $search, $auth)->toArray()['member'], 'title');
            sort($found);

            return $found;
        };
        self::assertSame(['Lovely maps', 'Too short'], $titles('maps', self::ADMIN));
        self::assertSame(['Too short'], $titles('grace', self::ADMIN));
        self::assertSame([], $titles('nothing', self::ADMIN));
        self::assertSame([], $titles('maps', self::CUSTOMER));
    }

    public function test_reviews_of_an_inactive_product_are_shown_to_admins_only(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client, 'withdrawn', false);
        $review = self::storeReview($product, 5);
        $iri = '/product_reviews/' . $review->getId();

        self::assertSame([], $client->request('GET', '/product_reviews')->toArray()['member']);
        $client->request('GET', $iri);
        self::assertResponseStatusCodeSame(404);

        self::assertCount(1, $client->request('GET', '/product_reviews', self::ADMIN)->toArray()['member']);
        $client->request('GET', $iri, self::ADMIN);
        self::assertResponseIsSuccessful();
    }

    public function test_a_review_waiting_for_moderation_is_shown_to_admins_only(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $iri = '/product_reviews/' . self::storeReview($product, 5, ReviewStatus::New, author: 'customer')->getId();

        foreach ([[], self::CUSTOMER, self::OTHER_CUSTOMER] as $auth) {
            $client->request('GET', $iri, $auth);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame('new', $client->request('GET', $iri, self::ADMIN)->toArray()['status']);
    }

    public function test_admins_list_reviews_by_status(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 5, ReviewStatus::Accepted, '2026-01-01', title: 'accepted');
        self::storeReview($product, 2, ReviewStatus::New, '2026-01-02', title: 'new');
        self::storeReview($product, 1, ReviewStatus::Rejected, '2026-01-03', title: 'rejected');

        self::assertSame(['rejected', 'new', 'accepted'], array_column($client->request('GET', '/product_reviews', self::ADMIN)->toArray()['member'], 'title'));
        self::assertSame(['new'], array_column($client->request('GET', '/product_reviews?status=new', self::ADMIN)->toArray()['member'], 'title'));
        self::assertSame(['rejected', 'new'], array_column($client->request('GET', '/product_reviews?status[]=new&status[]=rejected', self::ADMIN)->toArray()['member'], 'title'));
        self::assertSame([], $client->request('GET', '/product_reviews?status=new')->toArray()['member']);
        self::assertSame(['accepted'], array_column($client->request('GET', '/product_reviews?status[]=new&status[]=accepted')->toArray()['member'], 'title'));

        $response = $client->request('GET', '/product_reviews?status=spam', self::ADMIN);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Use new, accepted or rejected.', $response->toArray(false)['violations'][0]['message']);
    }

    public function test_an_admin_accepts_and_rejects_a_review(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();

        $accepted = $client->request('POST', $review['@id'] . '/accept', self::ADMIN)->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame('accepted', $accepted['status']);
        self::assertSame(['A clear guide'], array_column($client->request('GET', '/product_reviews')->toArray()['member'], 'title'));

        $rejected = $client->request('POST', $review['@id'] . '/reject', self::ADMIN)->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame('rejected', $rejected['status']);
        self::assertSame([], $client->request('GET', '/product_reviews')->toArray()['member']);

        $client->request('POST', $review['@id'] . '/accept', self::ADMIN);
        self::assertResponseStatusCodeSame(200);
    }

    public function test_moderating_a_review_twice_is_a_conflict(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();
        $client->request('POST', $review['@id'] . '/accept', self::ADMIN);

        $client->request('POST', $review['@id'] . '/accept', self::ADMIN);

        self::assertResponseStatusCodeSame(409);
    }

    public function test_an_admin_corrects_and_deletes_a_review(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();

        $patched = $client->request('PATCH', $review['@id'], self::ADMIN + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['title' => 'A clearer guide', 'comment' => 'Fixed typo.', 'rating' => 4, 'authorName' => 'A.', 'status' => 'accepted']])->toArray();
        self::assertResponseIsSuccessful();
        self::assertSame(['A clearer guide', 'Fixed typo.', 4, 'A.', 'new'], [$patched['title'], $patched['comment'], $patched['rating'], $patched['authorName'], $patched['status']]);

        $client->request('DELETE', $review['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', $review['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function nonAdmins(): iterable
    {
        yield 'a visitor' => [[], 401];
        yield 'the reviewer' => [self::CUSTOMER, 403];
        yield 'another customer' => [self::OTHER_CUSTOMER, 403];
    }

    /**
     * @param array<string, mixed> $auth
     */
    #[DataProvider('nonAdmins')]
    public function test_only_admins_moderate_reviews(array $auth, int $status): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();
        $client->request('POST', $review['@id'] . '/accept', self::ADMIN);

        foreach ([['POST', '/reject'], ['POST', '/accept'], ['DELETE', ''], ['PATCH', '']] as [$method, $suffix]) {
            $client->request($method, $review['@id'] . $suffix, $auth + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['title' => 'Changed']]);
            self::assertResponseStatusCodeSame($status, $method . $suffix);
        }
        $read = $client->request('GET', $review['@id'])->toArray();
        self::assertSame(['accepted', 'A clear guide'], [$read['status'], $read['title']]);
    }

    public function test_reviews_are_cacheable_for_visitors_and_private_for_admins(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 5);

        $client->request('GET', '/product_reviews');
        self::assertResponseHeaderSame('Cache-Control', 'max-age=0, public, s-maxage=60');

        $response = $client->request('GET', '/product_reviews', self::ADMIN);
        $directives = array_map('trim', explode(',', $response->getHeaders()['cache-control'][0]));
        self::assertContains('private', $directives);
        self::assertContains('no-store', $directives);
    }
}
