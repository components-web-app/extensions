<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('security', [
        'password_hashers' => [User::class => 'plaintext'],
        'providers' => [
            'users' => ['entity' => ['class' => User::class, 'property' => 'username']],
        ],
        'firewalls' => [
            'main' => [
                'stateless' => true,
                'provider' => 'users',
                'http_basic' => null,
                'json_login' => ['check_path' => 'login'],
            ],
        ],
    ]);
};
