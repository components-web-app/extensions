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

use Silverback\EcommerceBundle\Model\ReviewStatus;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ProductRatingTest extends FunctionalTestCase
{
    use ReviewTrait;

    public function test_a_product_without_reviews_has_no_rating(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        self::assertSame(['averageRating' => 0, 'reviewCount' => 0], self::rating($client, $product));
        $public = $client->request('GET', $product['@id'])->toArray();
        self::assertSame([0, 0], [$public['averageRating'], $public['reviewCount']]);
    }

    public function test_the_rating_is_the_average_of_accepted_reviews(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 5);
        self::storeReview($product, 5);
        self::storeReview($product, 4);
        self::storeReview($product, 1, ReviewStatus::New);
        self::storeReview($product, 1, ReviewStatus::Rejected);

        self::assertSame(['averageRating' => 4.67, 'reviewCount' => 3], self::rating($client, $product));
        $public = $client->request('GET', $product['@id'])->toArray();
        self::assertSame([4.67, 3], [$public['averageRating'], $public['reviewCount']]);
    }

    public function test_moderation_changes_the_rating(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        self::storeReview($product, 5);
        $first = self::writeReview($client, $product, self::CUSTOMER, ['rating' => 4])->toArray();
        $second = self::writeReview($client, $product, self::OTHER_CUSTOMER, ['rating' => 2])->toArray();
        self::assertSame(['averageRating' => 5, 'reviewCount' => 1], self::rating($client, $product));

        $client->request('POST', $first['@id'] . '/accept', self::ADMIN);
        self::assertSame(['averageRating' => 4.5, 'reviewCount' => 2], self::rating($client, $product));

        $client->request('POST', $second['@id'] . '/accept', self::ADMIN);
        self::assertSame(['averageRating' => 3.67, 'reviewCount' => 3], self::rating($client, $product));

        $client->request('PATCH', $second['@id'], self::ADMIN + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['rating' => 3]]);
        self::assertSame(['averageRating' => 4, 'reviewCount' => 3], self::rating($client, $product));

        $client->request('POST', $second['@id'] . '/reject', self::ADMIN);
        self::assertSame(['averageRating' => 4.5, 'reviewCount' => 2], self::rating($client, $product));

        $client->request('DELETE', $first['@id'], self::ADMIN);
        self::assertSame(['averageRating' => 5, 'reviewCount' => 1], self::rating($client, $product));
    }

    public function test_each_product_has_its_own_rating(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);
        $other = self::createProduct($client, 'another-book');
        self::storeReview($product, 5);
        self::storeReview($other, 2);

        self::assertSame(['averageRating' => 5, 'reviewCount' => 1], self::rating($client, $product));
        self::assertSame(['averageRating' => 2, 'reviewCount' => 1], self::rating($client, $other));
    }

    public function test_the_rating_cannot_be_written(): void
    {
        $client = static::createClient();
        $product = self::createProduct($client);

        $client->request('PATCH', $product['@id'], self::ADMIN + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['averageRating' => 5, 'reviewCount' => 9]]);

        self::assertSame(['averageRating' => 0, 'reviewCount' => 0], self::rating($client, $product));
    }
}
