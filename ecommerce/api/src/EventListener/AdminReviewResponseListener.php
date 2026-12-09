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

use Silverback\EcommerceBundle\Entity\ProductReview;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Admins see reviews that are waiting for moderation or rejected at the same URLs as everyone's accepted ones, so their
 * responses are never stored by a shared cache.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -1024)]
final readonly class AdminReviewResponseListener
{
    public function __construct(private Security $security)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (ProductReview::class !== $event->getRequest()->attributes->get('_api_resource_class') || !$this->security->isGranted('ROLE_ADMIN')) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'private, no-store');
        $headers->remove('Expires');
    }
}
