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

use ApiPlatform\Test\Client;
use League\Flysystem\FilesystemOperator;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

trait DownloadTrait
{
    use CheckoutTrait;

    /**
     * @return array<string, mixed>
     */
    protected static function createDownloadableVariant(Client $client, string $sku, int $price, ?string $path, string $format = 'PDF', ?string $title = null, string $contents = 'file contents'): array
    {
        $product = self::postProduct($client, ['title' => $title ?? $sku, 'active' => true]);
        if (null !== $path) {
            self::storage()->write($path, $contents);
        }

        return self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => $sku, 'format' => $format, 'price' => $price, 'filePath' => $path]);
    }

    /**
     * @param list<array<string, mixed>> $components
     *
     * @return array<string, mixed>
     */
    protected static function createBundleVariant(Client $client, string $sku, int $price, array $components, ?string $path = null): array
    {
        $product = self::postProduct($client, ['title' => 'The Ultimate Bundle', 'active' => true]);
        if (null !== $path) {
            self::storage()->write($path, 'bundle contents');
        }

        return self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => $sku, 'format' => 'PDF bundle', 'price' => $price, 'filePath' => $path, 'components' => array_column($components, '@id')]);
    }

    /**
     * @param list<array<string, mixed>> $variants
     * @param array<string, mixed>       $auth
     *
     * @return array<string, mixed>
     */
    protected static function unpaidOrder(Client $client, array $variants, array $auth = self::CUSTOMER): array
    {
        $basket = self::createBasket($client, $auth);
        foreach ($variants as $variant) {
            self::addLine($client, $basket, $variant, 1, $auth);
        }
        $response = self::checkout($client, $auth);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    /**
     * @param list<array<string, mixed>> $variants
     * @param array<string, mixed>       $auth
     *
     * @return array<string, mixed>
     */
    protected static function paidOrder(Client $client, array $variants, array $auth = self::CUSTOMER): array
    {
        $order = self::unpaidOrder($client, $variants, $auth);
        FakeProvider::answerWith('paid');
        self::pay($client, $order, $auth);
        self::assertResponseIsSuccessful();

        return self::readOrder($client, $order['@id'], $auth);
    }

    /**
     * @param array<string, mixed> $order
     */
    protected static function refund(Client $client, array $order): void
    {
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $auth
     *
     * @return list<array<string, mixed>>
     */
    protected static function downloads(Client $client, array $auth = self::CUSTOMER): array
    {
        $response = $client->request('GET', '/downloads', $auth);
        self::assertResponseIsSuccessful();

        return $response->toArray()['member'];
    }

    /**
     * @param array<string, mixed> $download
     * @param array<string, mixed> $auth
     */
    protected static function requestLink(Client $client, array $download, array $auth = self::CUSTOMER): ResponseInterface
    {
        return $client->request('POST', $download['@id'] . '/link', $auth + ['json' => []]);
    }

    /**
     * @param array<string, mixed> $download
     * @param array<string, mixed> $auth
     */
    protected static function linkFor(Client $client, array $download, array $auth = self::CUSTOMER): string
    {
        $response = self::requestLink($client, $download, $auth);
        self::assertResponseStatusCodeSame(200);

        return $response->toArray()['url'];
    }

    protected static function storage(): FilesystemOperator
    {
        $storage = static::getContainer()->get('test.downloads.storage.public');
        \assert($storage instanceof FilesystemOperator);

        return $storage;
    }
}
