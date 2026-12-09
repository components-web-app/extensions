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
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class ProductReviewTest extends FunctionalTestCase
{
    use ReviewTrait;

    public function test_a_signed_in_customer_writes_a_review_that_waits_for_moderation(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        $response = self::writeReview($client, $product, self::CUSTOMER, ['rating' => 4, 'title' => '  Useful  ', 'comment' => 'Clear chapters.', 'authorName' => ' Ada ']);

        self::assertResponseStatusCodeSame(201);
        $review = $response->toArray();
        self::assertSame($product['@id'], $review['product']);
        self::assertSame(4, $review['rating']);
        self::assertSame('Useful', $review['title']);
        self::assertSame('Clear chapters.', $review['comment']);
        self::assertSame('Ada', $review['authorName']);
        self::assertSame('new', $review['status']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $review['createdAt']));

        $client->request('GET', $review['@id']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $client->request('GET', '/product_reviews')->toArray()['member']);
    }

    public function test_a_visitor_who_is_not_signed_in_cannot_write_a_review(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        self::writeReview($client, $product, []);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, self::rating($client, $product)['reviewCount']);
        self::assertSame([], $client->request('GET', '/product_reviews', self::ADMIN)->toArray()['member']);
    }

    public function test_a_customer_cannot_set_the_status_or_the_author(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        $review = self::writeReview($client, $product, self::CUSTOMER, ['status' => 'accepted', 'author' => '/users/1', 'createdAt' => '2020-01-01T00:00:00+00:00'])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame('new', $review['status']);
        self::assertNotSame('2020-01-01T00:00:00+00:00', $review['createdAt']);
    }

    public function test_a_review_never_shows_who_wrote_it_beyond_the_name_they_chose(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();
        $client->request('POST', $review['@id'] . '/accept', self::ADMIN);

        foreach ([[], self::CUSTOMER, self::ADMIN] as $auth) {
            $body = $client->request('GET', $review['@id'], $auth)->getContent();
            self::assertStringNotContainsString('customer@example.com', $body);
            self::assertStringNotContainsString('"customer"', $body);
            self::assertSame(['@context', '@id', '@type', 'product', 'rating', 'title', 'comment', 'authorName', 'status', 'createdAt', '_metadata'], array_keys(json_decode($body, true)));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidReviews(): iterable
    {
        yield 'a rating of 0' => [['rating' => 0], 'rating', 'Choose a rating from 1 to 5 stars.'];
        yield 'a rating of 6' => [['rating' => 6], 'rating', 'Choose a rating from 1 to 5 stars.'];
        yield 'no title' => [['title' => '  '], 'title', 'Give your review a title.'];
        yield 'a long title' => [['title' => str_repeat('a', 256)], 'title', 'The title can have up to 255 characters.'];
        yield 'no comment' => [['comment' => ''], 'comment', 'Write your review.'];
        yield 'a long comment' => [['comment' => str_repeat('a', 5001)], 'comment', 'The review can have up to 5000 characters.'];
        yield 'no name' => [['authorName' => ' '], 'authorName', 'Give the name to show with your review.'];
        yield 'a long name' => [['authorName' => str_repeat('a', 65)], 'authorName', 'The name can have up to 64 characters.'];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('invalidReviews')]
    public function test_a_review_is_validated(array $fields, string $path, string $message): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        $response = self::writeReview($client, $product, self::CUSTOMER, $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([[$path, $message]], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
    }

    public function test_a_customer_reviews_a_product_once(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $other = self::createProduct($client, 'another-book');
        self::writeReview($client, $product);
        self::assertResponseStatusCodeSame(201);

        $response = self::writeReview($client, $product);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['product', 'You have already reviewed this product.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));

        self::writeReview($client, $other);
        self::assertResponseStatusCodeSame(201);
        self::writeReview($client, $product, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(201);
    }

    public function test_a_rejected_review_still_counts_as_the_customers_one_review(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $review = self::writeReview($client, $product)->toArray();
        $client->request('POST', $review['@id'] . '/reject', self::ADMIN);

        self::writeReview($client, $product);

        self::assertResponseStatusCodeSame(422);
    }

    public function test_an_inactive_product_cannot_be_reviewed(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client, 'withdrawn', false);

        $response = self::writeReview($client, $product);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['product', 'This product cannot be reviewed.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame([], $client->request('GET', '/product_reviews', self::ADMIN)->toArray()['member']);
    }

    public function test_admins_are_emailed_about_a_new_review(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'The Beekeeping Handbook', 'active' => true]);

        $review = self::writeReview($client, $product, self::CUSTOMER, ['rating' => 4, 'title' => 'Useful <b>book</b>', 'comment' => "Clear.\nWell organised.", 'authorName' => 'Ada'])->toArray();

        $emails = array_values(array_filter(self::lastEmails(), static fn (object $message): bool => $message instanceof Email));
        self::assertCount(1, $emails);
        $email = $emails[0];
        self::assertSame(['orders@example.com', 'owner@example.com'], array_map(static fn (Address $to): string => $to->getAddress(), $email->getTo()));
        self::assertSame('shop@example.com', $email->getFrom()[0]->getAddress());
        self::assertSame('New review of The Beekeeping Handbook: 4 out of 5', $email->getSubject());
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody()] as $body) {
            self::assertStringContainsString('The Beekeeping Handbook', $body);
            self::assertStringContainsString('4 out of 5', $body);
            self::assertStringContainsString('Ada', $body);
            self::assertStringContainsString('Well organised.', $body);
            self::assertStringContainsString(basename($review['@id']), $body);
            self::assertStringNotContainsString('customer@example.com', $body);
        }
        self::assertStringContainsString('Useful &lt;b&gt;book&lt;/b&gt;', (string) $email->getHtmlBody());
        self::assertSame([], TestLogger::records('critical'));
    }

    public function test_a_review_is_kept_when_its_email_cannot_be_sent(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $client->getKernelBrowser()->setServerParameter('HTTP_X_TEST_MAILER_FAILS', '1');

        $review = self::writeReview($client, $product)->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame('new', $client->request('GET', $review['@id'], self::ADMIN)->toArray()['status']);
        self::assertCount(1, TestLogger::records('critical'));
    }
}
