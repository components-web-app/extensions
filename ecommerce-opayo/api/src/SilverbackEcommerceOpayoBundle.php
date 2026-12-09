<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class SilverbackEcommerceOpayoBundle extends AbstractBundle
{
    protected string $extensionAlias = 'silverback_ecommerce_opayo';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('sandbox_host')->defaultValue(OpayoGatewayFactory::SANDBOX_HOST)->cannotBeEmpty()->info('The Pi API base URL an Opayo method with sandbox set uses.')->end()
                ->scalarNode('live_host')->defaultValue(OpayoGatewayFactory::LIVE_HOST)->cannotBeEmpty()->info('The Pi API base URL every other Opayo method uses.')->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('silverback_ecommerce')) {
            throw new \LogicException('The Opayo bundle needs the e-commerce bundle: register Silverback\EcommerceBundle\SilverbackEcommerceBundle as well.');
        }
    }

    /**
     * @param array{sandbox_host: string, live_host: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
        $container->services()->get(OpayoGatewayFactory::class)
            ->arg('$sandboxHost', $config['sandbox_host'])
            ->arg('$liveHost', $config['live_host']);
    }
}
