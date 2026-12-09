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

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Fails every email sent while handling a request with the header, as an unreachable mail server would.
 */
final readonly class FailingMailerListener
{
    public const string HEADER = 'X-Test-Mailer-Fails';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function __invoke(MessageEvent $event): void
    {
        if ($this->requestStack->getMainRequest()?->headers->has(self::HEADER)) {
            throw new TransportException('The test mail server is unreachable.');
        }
    }
}
