<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Ramsey\Uuid\Doctrine\UuidType;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->parameters()->set('env(TEST_DATABASE_PATH)', '%kernel.project_dir%/var/db.sqlite');
    $container->extension('doctrine', [
        'dbal' => [
            'driver' => 'pdo_sqlite',
            'path' => '%env(resolve:TEST_DATABASE_PATH)%',
            'types' => ['uuid' => UuidType::class],
        ],
        'orm' => [
            'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
            'mappings' => [
                'TestBundle' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => '%kernel.project_dir%/../TestBundle/Entity',
                    'prefix' => 'Silverback\\EcommerceBundle\\Tests\\Functional\\TestBundle\\Entity',
                ],
                ...'install' === $container->env() ? [
                    'Install' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => INSTALL_ENTITY_DIR,
                        'prefix' => 'App\\Entity',
                    ],
                ] : [
                    'TestCatalogue' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => '%kernel.project_dir%/../TestBundle/Catalogue',
                        'prefix' => 'Silverback\\EcommerceBundle\\Tests\\Functional\\TestBundle\\Catalogue',
                    ],
                ],
            ],
        ],
    ]);
    if ('install' === $container->env()) {
        return;
    }
    $container->extension('dama_doctrine_test', [
        'enable_static_connection' => true,
        'enable_static_meta_data_cache' => true,
        'enable_static_query_cache' => true,
    ]);
};
