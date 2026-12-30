<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use ApiPlatform\Test\Client;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

trait PaymentMethodTrait
{
    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    protected static function createFakeMethod(Client $client, string $code = 'fake-card', array $extra = []): array
    {
        return self::postAsAdmin($client, '/payment_methods', $extra + [
            'code' => $code,
            'name' => 'Fake card',
            'description' => 'Pay by fake card.',
            'instructions' => 'Your fake card is charged at once.',
            'gatewayFactory' => FakeGatewayFactory::NAME,
            'kind' => 'card',
            'position' => 5,
            'gatewayConfig' => ['apiKey' => FakeProvider::API_KEY, 'publicKey' => 'pk_fake', 'sandbox' => true, 'merchantId' => 'M-1'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function createOfflineMethod(Client $client, string $code = 'bank'): array
    {
        return self::postAsAdmin($client, '/payment_methods', [
            'code' => $code,
            'name' => 'Bank transfer',
            'instructions' => 'Pay to sort code 00-00-00, account 12345678.',
            'gatewayFactory' => 'offline',
            'kind' => 'offline',
        ]);
    }

    protected static function paymentMethod(string $code): PaymentMethod
    {
        $manager = self::entityManager();
        $manager->clear();
        $method = $manager->getRepository(PaymentMethod::class)->findOneBy(['code' => $code]);
        \assert($method instanceof PaymentMethod);

        return $method;
    }

    protected static function paymentManager(): PaymentManager
    {
        $manager = static::getContainer()->get(PaymentManager::class);
        \assert($manager instanceof PaymentManager);

        return $manager;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $payload
     *
     * @return array{Payment, GatewayResult}
     */
    protected static function startWith(array $order, string $method, array $payload): array
    {
        $entity = self::findOrder($order);
        $paymentMethod = self::entityManager()->getRepository(PaymentMethod::class)->findOneBy(['code' => $method]);
        \assert($paymentMethod instanceof PaymentMethod);

        $payment = self::paymentManager()->begin($entity, $paymentMethod);

        return [$payment, self::paymentManager()->send($payment, $paymentMethod, $payload, null)];
    }

    protected static function fakeTransaction(Payment $payment): string
    {
        return 'fake-tx-' . $payment->getVendorTxCode();
    }

    protected static function logText(): string
    {
        $text = '';
        foreach (TestLogger::records() as $record) {
            $context = array_map(static fn (mixed $value): mixed => $value instanceof \Throwable ? (string) $value : $value, $record['context']);
            $text .= $record['message'] . ' ' . json_encode($context, \JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
        }

        return $text;
    }

    protected static function newKey(): string
    {
        return Uuid::uuid4()->toString();
    }
}
