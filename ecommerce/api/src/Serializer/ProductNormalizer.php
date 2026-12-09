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

use Silverback\EcommerceBundle\Entity\AbstractProduct;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * A product lists its inactive variants, and any variants while it is not on sale, to admins only. Each normalised
 * variant is matched to its variant by the collection key, which API Platform keeps, so IRIs and partial groups are
 * filtered too.
 */
final class ProductNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'silverback_ecommerce_product_normalizer_called';

    public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker)
    {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof AbstractProduct);
        $context[self::ALREADY_CALLED] = true;
        $normalized = $this->normalizer->normalize($data, $format, $context);
        if (!\is_array($normalized) || !\is_array($normalized['variants'] ?? null) || $this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            return $normalized;
        }

        $variants = $data->getVariants();
        $normalized['variants'] = array_values(array_filter(
            $normalized['variants'],
            static fn (int|string $key): bool => true === $variants->get($key)?->isAvailable(),
            \ARRAY_FILTER_USE_KEY,
        ));

        return $normalized;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof AbstractProduct && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [AbstractProduct::class => false];
    }
}
