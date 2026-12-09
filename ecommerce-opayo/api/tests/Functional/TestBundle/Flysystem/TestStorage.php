<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Flysystem;

use League\Flysystem\InMemory\InMemoryFilesystemAdapter;

/**
 * One in-memory adapter for the whole test, since the client reboots the kernel between requests.
 */
final class TestStorage
{
    private static ?InMemoryFilesystemAdapter $adapter = null;

    public static function adapter(): InMemoryFilesystemAdapter
    {
        return self::$adapter ??= new InMemoryFilesystemAdapter();
    }

    public static function reset(): void
    {
        self::$adapter = null;
    }
}
