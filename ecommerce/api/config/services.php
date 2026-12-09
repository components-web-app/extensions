<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Silverback\EcommerceBundle\Catalogue\NoProductLinks;
use Silverback\EcommerceBundle\Catalogue\ProductLinksInterface;
use Silverback\EcommerceBundle\Checkout\CheckoutCustomerResolverInterface;
use Silverback\EcommerceBundle\Checkout\SignedInCustomerResolver;
use Silverback\EcommerceBundle\Controller\ApplePayDomainAssociationController;
use Silverback\EcommerceBundle\Controller\DownloadController;
use Silverback\EcommerceBundle\Controller\PaymentReturnController;
use Silverback\EcommerceBundle\Controller\ReceiptPdfController;
use Silverback\EcommerceBundle\Coupon\CouponUsageInterface;
use Silverback\EcommerceBundle\Coupon\OrderCouponUsage;
use Silverback\EcommerceBundle\Download\AllowDownloadAccess;
use Silverback\EcommerceBundle\Download\DownloadAccessCheckerInterface;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Review\MailerReviewRequestSender;
use Silverback\EcommerceBundle\Review\ReviewRequestSenderInterface;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->load('Silverback\\EcommerceBundle\\', '../src/')
        ->exclude([
            '../src/{Cwa,DependencyInjection,Entity,Model,Event,Exception,Money,SilverbackEcommerceBundle.php}',
            '../src/Import/*Snapshot.php',
            '../src/Validator/{BundleMembership,Iso8601,ValidGatewayConfig}.php',
            '../src/Payment/Gateway/{ClientData,ConnectionTestResult,GatewayAction,GatewayActionType,GatewayConfig,GatewayConfigField,GatewayOutcome,GatewayResult,StartContext,UnknownGatewayException}.php',
            '../src/Payment/Offline/OfflineGateway.php',
            '../src/Payment/Secret/{Secret,SecretsUnavailableException}.php',
            '../src/ApiResource',
        ]);

    $services->alias(CouponUsageInterface::class, OrderCouponUsage::class);
    $services->alias(CheckoutCustomerResolverInterface::class, SignedInCustomerResolver::class);

    $services->get(SecretBox::class)->arg('$key', param('silverback_ecommerce.secrets_key'));

    $services->alias(DownloadAccessCheckerInterface::class, AllowDownloadAccess::class);
    $services->alias(ProductLinksInterface::class, NoProductLinks::class);
    $services->alias(ReviewRequestSenderInterface::class, MailerReviewRequestSender::class);

    $services->get(PaymentReturnController::class)->public()->tag('controller.service_arguments');
    $services->get(ReceiptPdfController::class)->public()->tag('controller.service_arguments');
    $services->get(DownloadController::class)->public()->tag('controller.service_arguments');
    $services->get(ApplePayDomainAssociationController::class)->public()->tag('controller.service_arguments');
};
