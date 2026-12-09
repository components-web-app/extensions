<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceOpayoBundle\SilverbackEcommerceOpayoBundle;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

class SilverbackEcommerceOpayoBundleTest extends TestCase
{
    public function testTheHostsDefaultToOpayosSandboxAndLiveApis(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), []);

        self::assertSame([
            'sandbox_host' => 'https://sandbox.opayo.eu.elavon.com/api/v1',
            'live_host' => 'https://live.opayo.eu.elavon.com/api/v1',
        ], $config);
    }

    public function testAHostCannotBeEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['live_host' => '']]);
    }

    public function testItNeedsTheEcommerceBundle(): void
    {
        $container = new ContainerBuilder();
        $extension = (new SilverbackEcommerceOpayoBundle())->getContainerExtension();
        \assert(null !== $extension);
        $container->registerExtension($extension);

        $this->expectExceptionMessage('The Opayo bundle needs the e-commerce bundle');

        $extension->prepend($container);
    }

    private static function configuration(): ConfigurationInterface
    {
        $extension = (new SilverbackEcommerceOpayoBundle())->getContainerExtension();
        \assert($extension instanceof ConfigurationExtensionInterface);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        \assert(null !== $configuration);

        return $configuration;
    }
}
