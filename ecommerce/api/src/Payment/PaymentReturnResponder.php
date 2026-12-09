<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class PaymentReturnResponder
{
    private const int JSON_FLAGS = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR;

    public function __construct(
        private AppOrigin $appOrigin,
        #[Autowire(param: 'silverback_ecommerce.payment.return_path')]
        private string $returnPath,
    ) {
    }

    public function respond(Payment $payment, PaymentStatus $status): Response
    {
        return null === $payment->getChallengedAt() ? $this->redirect($payment, $status) : $this->postMessage($payment, $status);
    }

    public function text(string $message, int $status): Response
    {
        return self::private(new Response($message, $status, ['Content-Type' => 'text/plain; charset=UTF-8']));
    }

    private function redirect(Payment $payment, PaymentStatus $status): Response
    {
        $order = $payment->getOrder();
        $path = strtr($this->returnPath, [
            '{id}' => rawurlencode((string) $order->getId()),
            '{number}' => rawurlencode($order->getNumber()),
        ]);
        $query = http_build_query(['payment' => $payment->getVendorTxCode(), 'status' => $status->value]);

        return self::private(new RedirectResponse($this->appOrigin->value() . $path . (str_contains($path, '?') ? '&' : '?') . $query));
    }

    private function postMessage(Payment $payment, PaymentStatus $status): Response
    {
        $script = \sprintf(
            'window.parent.postMessage(%s, %s);',
            json_encode(['paymentId' => $payment->getVendorTxCode(), 'status' => $status->value], self::JSON_FLAGS),
            json_encode($this->appOrigin->value(), self::JSON_FLAGS),
        );
        $response = new Response(\sprintf('<!doctype html><html><head><meta charset="utf-8"><title>Payment</title></head><body><script>%s</script></body></html>', $script));
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Content-Security-Policy', \sprintf("default-src 'none'; script-src 'sha256-%s'; frame-ancestors %s", base64_encode(hash('sha256', $script, true)), $this->appOrigin->value()));

        return self::private($response);
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
