<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceBundle\Controller\ApplePayDomainAssociationController;
use Silverback\EcommerceBundle\Controller\DownloadController;
use Silverback\EcommerceBundle\Controller\PaymentReturnController;
use Silverback\EcommerceBundle\Controller\ReceiptPdfController;
use Silverback\EcommerceBundle\Download\DownloadLinks;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add(PaymentReturnController::ROUTE, '/payments/{paymentId}/return')
        ->controller(PaymentReturnController::class)
        ->methods(['GET', 'POST'])
        ->requirements(['paymentId' => '[0-9a-fA-F-]{36}'])
        ->stateless();
    $routes->add(DownloadLinks::ROUTE, '/downloads/{id}/file')
        ->controller(DownloadController::class)
        ->methods(['GET'])
        ->requirements(['id' => '[0-9a-fA-F-]{36}'])
        ->stateless();
    $routes->add(ReceiptPdfController::ROUTE, '/orders/{id}/receipt/pdf')
        ->controller(ReceiptPdfController::class)
        ->methods(['GET'])
        ->requirements(['id' => '[0-9a-fA-F-]{36}'])
        ->stateless();
    $routes->add(ReceiptPdfController::REFUND_ROUTE, '/orders/{id}/refunds/{refund}/receipt/pdf')
        ->controller(ReceiptPdfController::class)
        ->methods(['GET'])
        ->requirements(['id' => '[0-9a-fA-F-]{36}', 'refund' => '[1-9][0-9]{0,4}'])
        ->stateless();
    $routes->add(ApplePayDomainAssociationController::ROUTE, '/apple-pay/domain-association')
        ->controller(ApplePayDomainAssociationController::class)
        ->methods(['GET'])
        ->stateless();
};
