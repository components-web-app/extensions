<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Checkout;

use ApiPlatform\Test\Client;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceOpayoBundle\Tests\Functional\Basket\BasketTrait;
use Symfony\Contracts\HttpClient\ResponseInterface;

trait CheckoutTrait
{
    use BasketTrait;

    protected const array ADDRESS = [
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'address1' => '12 St James\'s Square',
        'city' => 'London',
        'postalCode' => 'SW1Y 4LB',
        'country' => 'GB',
    ];
    protected const string MERCHANT_SESSION_KEY = 'M1E996F5-A9BC-41FE-B088-E5B73DB94277';
    protected const string CARD_IDENTIFIER = 'C6F92981-8C2D-457A-AA1E-16EBCD6D3AC6';
    protected const string C_RES = 'eyJ0aHJlZURTU2VydmVyVHJhbnNJRCI6ImNyZXMtc2VjcmV0In0';
    protected const array BROWSER = [
        'javascriptEnabled' => true,
        'javaEnabled' => false,
        'language' => 'en-GB',
        'colorDepth' => 30,
        'screenHeight' => 1080,
        'screenWidth' => 1920,
        'timezoneOffset' => -60,
        'userAgent' => 'Mozilla/5.0 (Macintosh) Test',
    ];

    /**
     * @param array<string, mixed>      $auth
     * @param array<string, mixed>|null $json
     */
    protected static function checkout(Client $client, array $auth = self::CUSTOMER, ?string $idempotencyKey = null, ?array $json = ['billingAddress' => self::ADDRESS]): ResponseInterface
    {
        return $client->request('POST', '/checkout', $auth + [
            'json' => $json ?? [],
            'headers' => ['Idempotency-Key' => $idempotencyKey ?? Uuid::uuid4()->toString()],
        ]);
    }

    /**
     * @param array<string, int>   $variants SKU => price
     * @param array<string, mixed> $auth
     *
     * @return array<string, mixed>
     */
    protected static function placeOrder(Client $client, array $variants = ['bee-pdf' => 1299], array $auth = self::CUSTOMER): array
    {
        $basket = self::createBasket($client, $auth);
        foreach ($variants as $sku => $price) {
            self::addLine($client, $basket, self::createVariant($client, $sku, $price), 1, $auth);
        }
        $response = self::checkout($client, $auth);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $auth
     * @param array<string, mixed> $extra
     */
    protected static function pay(Client $client, array $order, array $auth = self::CUSTOMER, ?string $idempotencyKey = null, array $extra = []): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments', $auth + [
            'json' => $extra + ['method' => 'card', 'payload' => ['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'cardIdentifier' => self::CARD_IDENTIFIER], 'browser' => self::BROWSER, 'immediateAccessConsent' => true],
            'headers' => ['Idempotency-Key' => $idempotencyKey ?? Uuid::uuid4()->toString(), 'Accept' => 'application/ld+json'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function readOrder(Client $client, string $iri, array $auth = self::CUSTOMER): array
    {
        $response = $client->request('GET', $iri, $auth);
        self::assertResponseIsSuccessful();

        return $response->toArray();
    }

    protected static function notifyThreeDs(Client $client, string $paymentId, ?string $sessionData = null, string $cRes = self::C_RES, string $path = '/opayo/3ds'): ResponseInterface
    {
        return $client->request('POST', '/payments/' . $paymentId . $path, [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'extra' => ['parameters' => ['cres' => $cRes, 'threeDSSessionData' => $sessionData ?? $paymentId]],
        ]);
    }

    protected static function entityManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }

    /**
     * @param array<string, mixed> $order
     */
    protected static function findOrder(array $order): Order
    {
        $manager = self::entityManager();
        $manager->clear();
        $entity = $manager->find(Order::class, Uuid::fromString(basename($order['@id'])));
        \assert($entity instanceof Order);

        return $entity;
    }

    protected static function findPayment(string $paymentId): Payment
    {
        $manager = self::entityManager();
        $manager->clear();
        $payment = $manager->find(Payment::class, Uuid::fromString($paymentId));
        \assert($payment instanceof Payment);

        return $payment;
    }

    protected static function backdate(string $class, string $id, string $field, string $when): void
    {
        self::entityManager()->createQueryBuilder()
            ->update($class, 'entity')
            ->set('entity.' . $field, ':when')
            ->where('entity.id = :id')
            ->setParameter('when', new \DateTimeImmutable($when), 'datetime_immutable')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->execute();
    }

    /**
     * @param array<string, mixed> $order
     */
    protected static function refundedAt(array $order, string $when, int $number = 1): void
    {
        self::backdate(Order::class, basename($order['@id']), 'refundedAt', $when);
        self::entityManager()->createQueryBuilder()
            ->update(OrderRefund::class, 'refund')
            ->set('refund.refundedAt', ':when')
            ->where('refund.order = :order AND refund.number = :number')
            ->setParameter('when', new \DateTimeImmutable($when), 'datetime_immutable')
            ->setParameter('order', basename($order['@id']), 'uuid')
            ->setParameter('number', $number)
            ->getQuery()
            ->execute();
    }
}
