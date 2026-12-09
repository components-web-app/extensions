<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Download;

use Silverback\EcommerceBundle\Download\DownloadAccessCheckerInterface;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Model\CustomerInterface;

final class TestDownloadAccess implements DownloadAccessCheckerInterface
{
    private static ?string $refusal = null;

    /**
     * @var list<array{string, string}>
     */
    private static array $checked = [];

    public static function refuse(string $reason): void
    {
        self::$refusal = $reason;
    }

    /**
     * @return list<array{string, string}> the SKU and customer of each check
     */
    public static function checked(): array
    {
        return self::$checked;
    }

    public static function reset(): void
    {
        self::$refusal = null;
        self::$checked = [];
    }

    public function check(DownloadEntitlement $entitlement, CustomerInterface $customer): ?string
    {
        self::$checked[] = [$entitlement->getSku(), $customer->getUserIdentifier()];

        return self::$refusal;
    }
}
