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
    public function __construct(private ?string $origin)
    {
    }

    public function value(): string
    {
        $problem = $this->problem();
        if (null === $this->origin || null !== $problem) {
            throw new \LogicException((string) $problem);
        }

        return $this->origin;
    }

    /**
     * Why the origin can't be used and how to set it, or null when it can.
     */
    public function problem(): ?string
    {
        $fix = 'Set ECOMMERCE_APP_ORIGIN, or silverback_ecommerce.app_origin, to an origin such as https://example.com, with no path or trailing slash.';
        if (\in_array($this->origin, [null, '', 'https://', 'http://'], true)) {
            return 'The shop\'s web address is not set. ' . $fix;
        }

        return 1 === preg_match('#\Ahttps?://[A-Za-z0-9.-]+(:\d{1,5})?\z#', $this->origin) ? null : \sprintf('The shop\'s web address "%s" is not valid. %s', $this->origin, $fix);
    }
}
