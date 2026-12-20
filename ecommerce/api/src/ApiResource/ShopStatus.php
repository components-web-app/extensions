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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Silverback\EcommerceBundle\State\ShopStatusProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * What stops the shop working as set up, for its admins.
 */
#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/shop_status',
            security: "is_granted('ROLE_ADMIN')",
            provider: ShopStatusProvider::class,
        ),
    ],
    normalizationContext: ['groups' => [self::READ], 'skip_null_values' => false],
)]
final readonly class ShopStatus
{
    public const string READ = 'shop_status:read';

    /**
     * @param string|null $appOriginProblem why the shop's web address can't be used and how to set it, or null when it can
     */
    public function __construct(
        #[Groups([self::READ])]
        public ?string $appOriginProblem,
    ) {
    }
}
