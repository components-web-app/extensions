<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use Silverback\EcommerceBundle\State\PaymentGatewayProvider;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [
        new GetCollection(
            paginationEnabled: false,
            security: "is_granted('ROLE_ADMIN')",
            provider: PaymentGatewayProvider::class,
        ),
    ],
    normalizationContext: ['groups' => [self::READ]],
)]
final readonly class PaymentGateway
{
    public const string READ = 'payment_gateway:read';

    /**
     * @param list<string>                                                                                                            $kinds
     * @param list<array{name: string, label: string, type: string, required: bool, secret: bool, public: bool, kinds: list<string>}> $configFields
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        #[Groups([self::READ])]
        public string $name,
        #[Groups([self::READ])]
        public string $label,
        #[Groups([self::READ])]
        public array $kinds,
        #[Groups([self::READ])]
        public array $configFields,
    ) {
    }
}
