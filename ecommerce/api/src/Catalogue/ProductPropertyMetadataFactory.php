<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Catalogue;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use Silverback\EcommerceBundle\Entity\AbstractProduct;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ObjectType;

/**
 * A property typed as the abstract product is described as the site's product class, which is the API resource.
 */
#[AsDecorator('api_platform.metadata.property.metadata_factory')]
final readonly class ProductPropertyMetadataFactory implements PropertyMetadataFactoryInterface
{
    /**
     * @param class-string<AbstractProduct> $productClass
     */
    public function __construct(
        #[AutowireDecorated] private PropertyMetadataFactoryInterface $decorated,
        #[Autowire(param: 'silverback_ecommerce.product_class')] private string $productClass,
    ) {
    }

    public function create(string $resourceClass, string $property, array $options = []): ApiProperty
    {
        $metadata = $this->decorated->create($resourceClass, $property, $options);
        $type = $metadata->getNativeType();
        if (null === $type || !$type->isSatisfiedBy(static fn (Type $type): bool => $type instanceof ObjectType && AbstractProduct::class === $type->getClassName())) {
            return $metadata;
        }
        $product = Type::object($this->productClass);

        return $metadata->withNativeType($type->isNullable() ? Type::nullable($product) : $product);
    }
}
