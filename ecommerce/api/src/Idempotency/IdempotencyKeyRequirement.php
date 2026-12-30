<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Idempotency;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Routes with the ROUTE_DEFAULT default need an Idempotency-Key header. The API Components Bundle reserves the key
 * and replays the first response to a retry with it.
 */
final readonly class IdempotencyKeyRequirement
{
    public const string ROUTE_DEFAULT = '_ecommerce_idempotent';
    public const string HEADER = 'Idempotency-Key';

    #[AsEventListener(KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get(self::ROUTE_DEFAULT)) {
            return;
        }
        if ('' !== trim((string) $request->headers->get(self::HEADER))) {
            return;
        }

        $event->setResponse(new JsonResponse([
            'title' => Response::$statusTexts[Response::HTTP_BAD_REQUEST],
            'detail' => \sprintf('Send an %s header holding a new UUID for each attempt.', self::HEADER),
            'status' => Response::HTTP_BAD_REQUEST,
        ], Response::HTTP_BAD_REQUEST, ['Content-Type' => 'application/problem+json']));
    }
}
