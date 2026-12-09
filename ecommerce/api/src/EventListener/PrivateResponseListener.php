<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\EventListener;

use Silverback\EcommerceBundle\ApiResource\PaymentGateway;
use Silverback\EcommerceBundle\ApiResource\SalesReportRow;
use Silverback\EcommerceBundle\ApiResource\SalesSummary;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Entity\CustomerAddress;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: -1024)]
final readonly class PrivateResponseListener
{
    private const array RESOURCES = [Basket::class, BasketLine::class, Coupon::class, CustomerAddress::class, DownloadEntitlement::class, Order::class, PaymentMethod::class, PaymentGateway::class, SalesReportRow::class, SalesSummary::class];

    public function __invoke(ResponseEvent $event): void
    {
        $resource = $event->getRequest()->attributes->get('_api_resource_class');
        if (!\in_array($resource, self::RESOURCES, true)) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'private, no-store');
        $headers->remove('Expires');
    }
}
