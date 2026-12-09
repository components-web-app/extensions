<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Detaches the signed-in user from the entity manager once the firewall has loaded it, as a stateless token provider
 * that loads users elsewhere would leave it.
 */
final readonly class DetachUserListener
{
    public const string HEADER = 'X-Test-Detach-User';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->headers->has(self::HEADER)) {
            $this->entityManager->clear();
        }
    }
}
