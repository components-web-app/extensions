<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Silverback\EcommerceBundle\Catalogue\ProductLinksInterface;
use Silverback\EcommerceBundle\Coupon\CouponUsageInterface;
use Silverback\EcommerceBundle\Coupon\OrderCouponUsage;
use Silverback\EcommerceBundle\Download\DownloadAccessCheckerInterface;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Controller\LoginController;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Catalogue\TestProductLinks;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Coupon\TestCouponUsage;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Doctrine\OrderSequenceRace;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Download\TestDownloadAccess;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\DetachUserListener;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\FailingMailerListener;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Flysystem\TestStorage;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Review\TestReviewRequestSender;
use Silverback\EcommerceBundle\Review\ReviewRequestSenderInterface;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\RateLimiter\TestLimiterStorage;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Mailer\Event\MessageEvent;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $services->set('logger', TestLogger::class);
    $services->set(TestCouponUsage::class)->args([service(OrderCouponUsage::class)]);
    $services->alias(CouponUsageInterface::class, TestCouponUsage::class);
    $services->set(OpayoMock::class);
    $services->set(FakeGatewayFactory::class)->autoconfigure();
    $services->set('silverback_ecommerce_opayo.http_client', MockHttpClient::class)->args([service(OpayoMock::class), OpayoMock::HOST]);
    $services->set(TestReviewRequestSender::class)->decorate(ReviewRequestSenderInterface::class)->args([service('.inner')]);
    $recorder = $services->set(EventRecorder::class);
    foreach (EventRecorder::EVENTS as $event) {
        $recorder->tag('kernel.event_listener', ['event' => $event]);
    }
    $services->set(DetachUserListener::class)->autowire()->tag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => 7]);
    $services->set(FailingMailerListener::class)->autowire()->tag('kernel.event_listener', ['event' => MessageEvent::class]);
    $services->set(OrderSequenceRace::class)->tag('doctrine.middleware');
    $services->set('silverback_ecommerce.coupon_limiter.storage', TestLimiterStorage::class);
    $services->set('silverback_ecommerce.review_limiter.storage', TestLimiterStorage::class);
    $services->set(LoginController::class)->public()->tag('controller.service_arguments');
    $services->set(TestDownloadAccess::class);
    $services->alias(DownloadAccessCheckerInterface::class, TestDownloadAccess::class);
    $services->set(TestProductLinks::class);
    $services->alias(ProductLinksInterface::class, TestProductLinks::class);
    $services->set('test.downloads.adapter', InMemoryFilesystemAdapter::class)->factory([TestStorage::class, 'adapter']);
    $services->alias('test.downloads.storage.public', 'test.downloads.storage')->public();
    $services->alias('test.order_importer', OrderImporter::class)->public();
};
