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

use ApiPlatform\Test\Client;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\Product;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Silverback\EcommerceBundle\Model\ReviewStatus;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Contracts\HttpClient\ResponseInterface;

trait ReviewTrait
{
    /**
     * @return array<string, mixed>
     */
    protected static function createProduct(Client $client, string $slug = 'the-book', bool $active = true): array
    {
        return self::postProduct($client, ['title' => ucfirst(str_replace('-', ' ', $slug)), 'active' => $active]);
    }

    /**
     * @param array<string, mixed> $product
     * @param array<string, mixed> $auth
     * @param array<string, mixed> $fields
     */
    protected static function writeReview(Client $client, array $product, array $auth = self::CUSTOMER, array $fields = []): ResponseInterface
    {
        return $client->request('POST', '/product_reviews', $auth + ['json' => $fields + [
            'product' => $product['@id'],
            'rating' => 5,
            'title' => 'A clear guide',
            'comment' => 'Practical and well organised.',
            'authorName' => 'Ada',
        ]]);
    }

    /**
     * @param array<string, mixed> $product
     */
    protected static function storeReview(array $product, int $rating, ReviewStatus $status = ReviewStatus::Accepted, string $createdAt = 'now', ?string $author = null, string $title = 'A review'): ProductReview
    {
        $manager = self::reviewManager();
        $entity = $manager->find(Product::class, basename($product['@id']));
        \assert($entity instanceof Product);
        $user = null === $author ? null : $manager->getRepository(User::class)->findOneBy(['username' => $author]);
        $review = new ProductReview($entity, $user, $rating, $title, 'A comment.', 'Reader', new \DateTimeImmutable($createdAt));
        $review->setStatus($status);
        $manager->persist($review);
        $manager->flush();
        $manager->clear();

        return $review;
    }

    /**
     * @param array<string, mixed> $product
     *
     * @return array{averageRating: float|int, reviewCount: int}
     */
    protected static function rating(Client $client, array $product): array
    {
        $read = $client->request('GET', $product['@id'], self::ADMIN)->toArray();

        return ['averageRating' => $read['averageRating'], 'reviewCount' => $read['reviewCount']];
    }

    private static function reviewManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
