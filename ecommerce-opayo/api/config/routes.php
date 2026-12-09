<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceOpayoBundle\Controller\OpayoThreeDsController;
use Silverback\EcommerceOpayoBundle\OpayoPiGateway;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add(OpayoPiGateway::THREE_DS_ROUTE, '/payments/{paymentId}/opayo/3ds')
        ->controller(OpayoThreeDsController::class)
        ->methods(['POST'])
        ->requirements(['paymentId' => '[0-9a-fA-F-]{36}'])
        ->stateless();
};
