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

use Silverback\EcommerceBundle\Catalogue\ProductLinksInterface;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class BasketLineNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'silverback_ecommerce_basket_line_normalizer_called';

    public function __construct(private readonly ProductLinksInterface $links)
    {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof BasketLine);
        $context[self::ALREADY_CALLED] = true;
        $normalized = $this->normalizer->normalize($data, $format, $context);
        $groups = (array) ($context['groups'] ?? []);
        if (!\is_array($normalized) || [] === array_intersect(['basket:read', 'basket_line:read'], $groups)) {
            return $normalized;
        }

        $variant = $data->getVariant();

        return $normalized + [
            'imageUrl' => null === $variant ? null : $this->links->imageUrl($variant),
            'pageUrl' => null === $variant ? null : $this->links->pageUrl($variant),
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof BasketLine && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [BasketLine::class => false];
    }
}
