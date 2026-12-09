<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('api_platform', [
        'mapping' => ['paths' => ['%kernel.project_dir%/../TestBundle/Entity', 'install' === $container->env() ? INSTALL_ENTITY_DIR : '%kernel.project_dir%/../TestBundle/Catalogue']],
        'formats' => ['jsonld' => ['application/ld+json']],
        'patch_formats' => ['json' => ['application/merge-patch+json']],
        'enable_swagger_ui' => false,
        'enable_re_doc' => false,
        'mercure' => ['enabled' => false],
        'defaults' => [
            'extra_properties' => ['rfc_7807_compliant_errors' => true],
            'cache_headers' => ['max_age' => 0, 'shared_max_age' => 60, 'vary' => ['Content-Type', 'Authorization']],
        ],
    ]);
};
