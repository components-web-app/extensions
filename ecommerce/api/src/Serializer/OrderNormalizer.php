<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Serializer;

use ApiPlatform\Metadata\CollectionOperationInterface;
use Silverback\EcommerceBundle\Checkout\CheckoutAgreements;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Payment\Gateway\RefundingGatewayInterface;
use Silverback\EcommerceBundle\Payment\PaymentGateways;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class OrderNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'silverback_ecommerce_order_normalizer_called';

    public function __construct(private readonly CheckoutAgreements $agreements, private readonly PaymentGateways $gateways)
    {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof Order);
        $context[self::ALREADY_CALLED] = true;
        $normalized = $this->normalizer->normalize($data, $format, $context);
        if (!\is_array($normalized) || !\in_array('order:read', (array) ($context['groups'] ?? []), true)) {
            return $normalized;
        }

        $normalized += [
            'termsAcceptanceRequired' => $this->agreements->termsAcceptanceRequired($data),
            'immediateAccessConsentRequired' => $this->agreements->immediateAccessConsentRequired($data),
        ];
        if (\in_array(AdminOrderContextBuilder::GROUP, (array) $context['groups'], true) && !($context['operation'] ?? null) instanceof CollectionOperationInterface) {
            $normalized['refundableThroughProvider'] = $this->refundableThroughProvider($data);
        }

        return $normalized;
    }

    private function refundableThroughProvider(Order $order): bool
    {
        foreach ($order->getPayments() as $payment) {
            if ($order->isPaidBy($payment)) {
                return $this->gateways->forPayment($payment) instanceof RefundingGatewayInterface;
            }
        }

        return false;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Order && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Order::class => false];
    }
}
