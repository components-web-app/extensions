<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Silverback\EcommerceOpayoBundle\Controller\OpayoThreeDsController;
use Silverback\EcommerceOpayoBundle\OpayoGatewayFactory;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->set(OpayoGatewayFactory::class);
    $services->set(OpayoThreeDsController::class)->public()->tag('controller.service_arguments');

    $services->set('silverback_ecommerce_opayo.http_client', HttpClientInterface::class)
        ->factory([HttpClient::class, 'create'])
        ->args([['timeout' => 30, 'max_duration' => 60]]);
};
