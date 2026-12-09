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

use Silverback\EcommerceBundle\Basket\BasketPricer;
use Silverback\EcommerceBundle\Entity\Basket;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class BasketNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'silverback_ecommerce_basket_normalizer_called';

    public function __construct(private readonly BasketPricer $pricer)
    {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof Basket);
        $context[self::ALREADY_CALLED] = true;
        $normalized = $this->normalizer->normalize($data, $format, $context);
        if (!\is_array($normalized) || !\in_array('basket:read', (array) ($context['groups'] ?? []), true)) {
            return $normalized;
        }

        $price = $this->pricer->price($data);

        return $normalized + [
            'discount' => $price->discount,
            'total' => $price->total,
            'couponCode' => $price->couponCode,
            'couponProblem' => $price->couponProblem,
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Basket && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Basket::class => false];
    }
}
