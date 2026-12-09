<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Payment\PaymentReturnResponder;
use Symfony\Component\HttpFoundation\Response;

class PaymentReturnResponderTest extends TestCase
{
    public function testARedirectReturnSendsTheBrowserToTheReturnPathWithTheStatus(): void
    {
        $response = self::responder('/checkout/{number}/done?from=pay')->respond(PaymentFixtures::payment(), PaymentStatus::Succeeded);

        self::assertSame([302, 'https://app.example.com/checkout/TEST-000001/done?from=pay&payment=22222222-2222-4222-8222-222222222222&status=succeeded'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertPrivate($response);
    }

    public function testAChallengedPaymentPostsItsStatusToTheAppWindowOnly(): void
    {
        $payment = PaymentFixtures::payment();
        $payment->markChallengedAt(new \DateTimeImmutable());

        $response = self::responder()->respond($payment, PaymentStatus::Failed);

        $script = 'window.parent.postMessage({"paymentId":"22222222-2222-4222-8222-222222222222","status":"failed"}, "https://app.example.com");';
        self::assertStringContainsString('<script>' . $script . '</script>', (string) $response->getContent());
        self::assertSame(
            ['text/html; charset=UTF-8', \sprintf("default-src 'none'; script-src 'sha256-%s'; frame-ancestors https://app.example.com", base64_encode(hash('sha256', $script, true)))],
            [$response->headers->get('Content-Type'), $response->headers->get('Content-Security-Policy')],
        );
        self::assertPrivate($response);
    }

    public function testATextAnswerIsPrivateToo(): void
    {
        $response = self::responder()->text('Nope.', 400);

        self::assertSame([400, 'Nope.', 'text/plain; charset=UTF-8'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('Content-Type')]);
        self::assertPrivate($response);
    }

    private static function responder(string $returnPath = '/checkout/complete/{id}'): PaymentReturnResponder
    {
        return new PaymentReturnResponder(new AppOrigin('https://app.example.com'), $returnPath);
    }

    private static function assertPrivate(Response $response): void
    {
        self::assertSame(['no-store, private', 'no-referrer', 'nosniff'], [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy'), $response->headers->get('X-Content-Type-Options')]);
    }
}
