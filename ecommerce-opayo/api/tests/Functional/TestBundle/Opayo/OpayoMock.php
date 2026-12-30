<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands in for Opayo: answers each request with the next queued response and fails the test on an unexpected one.
 */
final class OpayoMock
{
    public const string HOST = 'https://opayo.test/api/v1';
    public const string TRANSACTION_ID = 'D5B4E9F6-8A4C-1D3B-AF9E-1234567890AB';

    /**
     * @var list<MockResponse>
     */
    private static array $queue = [];

    /**
     * @var list<array{method: string, url: string, headers: array<string, list<string>>, body: mixed, maxDuration: float}>
     */
    private static array $requests = [];

    public static function queue(MockResponse ...$responses): void
    {
        array_push(self::$queue, ...$responses);
    }

    public static function reset(): void
    {
        self::$queue = [];
        self::$requests = [];
    }

    public static function pending(): int
    {
        return \count(self::$queue);
    }

    /**
     * @return list<array{method: string, url: string, headers: array<string, list<string>>, body: mixed, maxDuration: float}>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    /**
     * @return array{method: string, url: string, headers: array<string, list<string>>, body: mixed, maxDuration: float}
     */
    public static function lastRequest(): array
    {
        return self::$requests[array_key_last(self::$requests)] ?? throw new \LogicException('Opayo was not called.');
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $body = $options['body'] ?? null;
        self::$requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $options['normalized_headers'] ?? [],
            'body' => \is_string($body) && '' !== $body ? json_decode($body, true) : null,
            'maxDuration' => (float) ($options['max_duration'] ?? 0),
        ];

        return array_shift(self::$queue) ?? throw new \LogicException(\sprintf('Unexpected Opayo request: %s %s', $method, $url));
    }

    public static function merchantSessionKey(string $key): MockResponse
    {
        return self::json(201, ['merchantSessionKey' => $key, 'expiry' => '2026-11-23T12:06:40.000+00:00']);
    }

    public static function paid(int $amount, string $currency = 'EUR', string $transactionId = self::TRANSACTION_ID): MockResponse
    {
        return self::json(201, self::transaction('Ok', '0000', 'The Authorisation was Successful.', $amount, $currency, $transactionId));
    }

    public static function declined(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(422, self::transaction('NotAuthed', '2000', 'The Authorisation was Declined by the bank.', $amount, $currency));
    }

    public static function challenge(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(202, [
            'statusCode' => '2021',
            'statusDetail' => 'Please redirect your customer to the ACSURL to complete the 3DS Transaction',
            'transactionId' => self::TRANSACTION_ID,
            'status' => '3DAuth',
            'acsUrl' => 'https://acs.example.com/challenge',
            'cReq' => 'eyJtZXNzYWdlVHlwZSI6IkNSZXEifQ',
            'amount' => ['totalAmount' => $amount, 'saleAmount' => $amount, 'surchargeAmount' => 0],
            'currency' => $currency,
            'paymentMethod' => ['card' => ['cardType' => 'Visa', 'lastFourDigits' => '0006', 'expiryDate' => '0329']],
        ]);
    }

    public static function stillChallenging(): MockResponse
    {
        return self::json(200, ['statusCode' => '2021', 'statusDetail' => 'Waiting for 3-D Secure', 'transactionId' => self::TRANSACTION_ID, 'status' => '3DAuth']);
    }

    public static function threeDsVersionOne(): MockResponse
    {
        return self::json(202, [
            'statusCode' => '2007',
            'statusDetail' => 'Please redirect your customer to the ACSURL, passing the MD and PaReq.',
            'transactionId' => self::TRANSACTION_ID,
            'status' => '3DAuth',
            'acsUrl' => 'https://acs.example.com/v1',
            'paReq' => 'eJxVUu1ugjAUfZWG/4o0',
        ]);
    }

    public static function validationErrors(): MockResponse
    {
        return self::json(422, ['errors' => [
            ['description' => 'Card identifier has expired', 'property' => 'paymentMethod.card.cardIdentifier', 'clientMessage' => 'Your card details have expired. Please enter them again.', 'code' => 1002],
        ]]);
    }

    public static function refunded(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(201, self::transaction('Ok', '0000', 'The Refund was Successful.', $amount, $currency, 'REFUND-0000-0000-0000-000000000001'));
    }

    public static function payPalRedirect(string $redirectUrl = 'https://www.sandbox.paypal.com/checkoutnow?token=7A745039NY355690Y', string $transactionId = self::TRANSACTION_ID): MockResponse
    {
        return self::json(202, [
            'transactionId' => $transactionId,
            'transactionType' => 'Payment',
            'status' => 'Redirect',
            'statusCode' => '2023',
            'statusDetail' => 'Transaction registered, redirect client to wallet server.',
            'paymentMethod' => ['paypal' => ['redirectUrl' => $redirectUrl, 'orderId' => '7A745039NY355690Y']],
        ]);
    }

    public static function payPalPaid(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(200, ['paymentMethod' => ['paypal' => ['orderId' => '7A745039NY355690Y']]] + self::transaction('Ok', '0000', 'The Authorisation was Successful.', $amount, $currency));
    }

    public static function payPalCancelled(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(200, ['paymentMethod' => ['paypal' => ['orderId' => '7A745039NY355690Y']]] + self::transaction('NotAuthed', '2000', 'The customer cancelled the payment at PayPal.', $amount, $currency));
    }

    /**
     * @return array<string, string>
     */
    public static function applePaySessionBody(): array
    {
        return [
            'status' => 'Ok',
            'statusDetail' => 'Session created successfully.',
            'epochTimestamp' => '1570100718688',
            'expiresAt' => '1570104318688',
            'merchantSessionIdentifier' => 'SSH5F0F7A8B1C2D3E4F',
            'nonce' => '1a2b3c4d',
            'merchantIdentifier' => 'MERCHANT-IDENTIFIER-HASH',
            'domainName' => 'shop.example.com',
            'displayName' => 'Test shop',
            'sessionValidationToken' => 'session-validation-token-1',
            'signature' => 'session-signature',
        ];
    }

    public static function applePaySession(): MockResponse
    {
        return self::json(201, self::applePaySessionBody());
    }

    public static function walletPaid(int $amount, string $currency = 'EUR'): MockResponse
    {
        return self::json(201, ['paymentMethod' => ['card' => ['expiryDate' => '1229']]] + self::transaction('Ok', '0000', 'The Authorisation was Successful.', $amount, $currency));
    }

    public static function walletNotEnrolled(): MockResponse
    {
        return self::json(500, ['description' => 'Vendor not enrolled with this wallet type', 'code' => 1030]);
    }

    public static function serverError(): MockResponse
    {
        return self::json(500, ['code' => 1000, 'description' => 'Internal error']);
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function json(int $status, array $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['Content-Type' => 'application/json']]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function transaction(string $status, string $statusCode, string $statusDetail, int $amount, string $currency, string $transactionId = self::TRANSACTION_ID): array
    {
        return [
            'transactionId' => $transactionId,
            'transactionType' => 'Payment',
            'status' => $status,
            'statusCode' => $statusCode,
            'statusDetail' => $statusDetail,
            'retrievalReference' => 13003478,
            'bankAuthorisationCode' => '999777',
            'paymentMethod' => ['card' => ['cardType' => 'Visa', 'lastFourDigits' => '0006', 'expiryDate' => '0329']],
            'amount' => ['totalAmount' => $amount, 'saleAmount' => $amount, 'surchargeAmount' => 0],
            'currency' => $currency,
            '3DSecure' => ['status' => 'Authenticated'],
        ];
    }
}
