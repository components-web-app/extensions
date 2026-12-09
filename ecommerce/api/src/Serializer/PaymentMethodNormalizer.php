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

use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class PaymentMethodNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'silverback_ecommerce_payment_method_normalizer_called';

    public function __construct(private readonly PaymentMethodConfigurator $configurator)
    {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof PaymentMethod);
        $groups = (array) ($context['groups'] ?? []);
        $context[self::ALREADY_CALLED] = true;
        $normalized = $this->normalizer->normalize($data, $format, $context);
        if (!\is_array($normalized) || !\in_array(PaymentMethod::READ, $groups, true)) {
            return $normalized;
        }
        $normalized['publicConfig'] = (object) $this->configurator->publicView($data);
        if (\in_array(AdminPaymentMethodContextBuilder::GROUP, $groups, true)) {
            $normalized['gatewayConfig'] = (object) $this->configurator->adminView($data);
        }

        return $normalized;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof PaymentMethod && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [PaymentMethod::class => false];
    }
}
