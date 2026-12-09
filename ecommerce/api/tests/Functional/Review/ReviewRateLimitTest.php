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

use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ReviewRateLimitTest extends FunctionalTestCase
{
    use ReviewTrait;

    public function test_a_customer_can_write_five_reviews_an_hour(): void
    {
        $client = static::createClient();
        for ($book = 1; $book <= 5; ++$book) {
            self::writeReview($client, self::createProduct($client, 'book-' . $book));
            self::assertResponseStatusCodeSame(201);
        }
        $sixth = self::createProduct($client, 'book-6');

        $response = self::writeReview($client, $sixth);

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $response->getHeaders(false)['retry-after'][0]);

        $client->getKernelBrowser()->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        self::writeReview($client, $sixth);
        self::assertResponseStatusCodeSame(429);
        self::assertSame(5, $client->request('GET', '/product_reviews', self::ADMIN)->toArray()['totalItems']);
    }

    public function test_an_ip_address_can_send_five_reviews_an_hour_across_customers(): void
    {
        $client = static::createClient();
        for ($book = 1; $book <= 5; ++$book) {
            self::writeReview($client, self::createProduct($client, 'book-' . $book), 3 === $book ? self::OTHER_CUSTOMER : self::CUSTOMER);
            self::assertResponseStatusCodeSame(201);
        }
        $sixth = self::createProduct($client, 'book-6');

        self::writeReview($client, $sixth, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(429);

        $client->getKernelBrowser()->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        self::writeReview($client, $sixth, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(201);
    }

    public function test_a_refused_review_counts_towards_the_limit(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        for ($try = 1; $try <= 5; ++$try) {
            self::writeReview($client, $product, self::CUSTOMER, ['rating' => 9]);
            self::assertResponseStatusCodeSame(422);
        }

        self::writeReview($client, $product);

        self::assertResponseStatusCodeSame(429);
    }
}
