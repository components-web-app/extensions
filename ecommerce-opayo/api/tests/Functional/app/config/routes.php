<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Controller\LoginController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('.', 'api_platform');
    $routes->import('@SilverbackEcommerceBundle/config/routes.php');
    $routes->import('@SilverbackEcommerceOpayoBundle/config/routes.php');
    $routes->add('login', '/login')->controller(LoginController::class)->methods(['POST']);
};
