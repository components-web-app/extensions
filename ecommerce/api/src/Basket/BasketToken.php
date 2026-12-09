<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Basket;

use Silverback\EcommerceBundle\Entity\Basket;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class BasketToken
{
    public const string COOKIE = 'ecommerce_basket';
    private const string ATTRIBUTE = '_ecommerce_basket_token';
    public const int LIFETIME_DAYS = 30;
    private const string LIFETIME = '+' . self::LIFETIME_DAYS . ' days';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function hashFromRequest(?Request $request = null): ?string
    {
        $token = ($request ?? $this->requestStack->getMainRequest())?->cookies->get(self::COOKIE);

        return \is_string($token) && '' !== $token ? self::hash($token) : null;
    }

    public function issue(Basket $basket): void
    {
        $token = bin2hex(random_bytes(32));
        $basket->setTokenHash(self::hash($token));
        $this->requestStack->getMainRequest()?->attributes->set(self::ATTRIBUTE, $token);
    }

    public function forget(Request $request): void
    {
        if ($request->cookies->has(self::COOKIE)) {
            $request->attributes->set(self::ATTRIBUTE, false);
        }
    }

    #[AsEventListener(KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->attributes->has(self::ATTRIBUTE)) {
            return;
        }

        $token = $request->attributes->get(self::ATTRIBUTE);
        $headers = $event->getResponse()->headers;
        if (\is_string($token)) {
            $headers->setCookie(Cookie::create(self::COOKIE, $token, new \DateTimeImmutable(self::LIFETIME), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));

            return;
        }
        $headers->clearCookie(self::COOKIE, '/', null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
