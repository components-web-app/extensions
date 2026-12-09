<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

/**
 * The origin of the site's front end: the only window the 3-D Secure page talks to, and the website named to the card
 * schemes.
 */
final readonly class AppOrigin
{
    public function __construct(private string $origin)
    {
    }

    public function value(): string
    {
        if (1 !== preg_match('#\Ahttps?://[A-Za-z0-9.-]+(:\d{1,5})?\z#', $this->origin)) {
            throw new \LogicException('silverback_ecommerce.app_origin must be an origin such as https://example.com, with no path or trailing slash.');
        }

        return $this->origin;
    }
}
