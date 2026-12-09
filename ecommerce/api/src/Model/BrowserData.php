<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the customer's browser reports for 3-D Secure, checked against the card schemes' limits. The IP address and
 * Accept header are taken from the request, never from the body.
 */
final class BrowserData
{
    private const array COLOUR_DEPTHS = [1, 4, 8, 15, 16, 24, 32, 48];

    public bool $javascriptEnabled = true;

    public bool $javaEnabled = false;

    #[Assert\NotBlank]
    #[Assert\Length(max: 8)]
    #[Assert\Regex(pattern: '/\A[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*\z/')]
    public string $language = '';

    #[Assert\Choice(choices: [1, 4, 8, 15, 16, 24, 30, 32, 48])]
    public int $colorDepth = 24;

    #[Assert\Range(min: 0, max: 999999)]
    public int $screenHeight = 0;

    #[Assert\Range(min: 0, max: 999999)]
    public int $screenWidth = 0;

    #[Assert\Range(min: -840, max: 840)]
    public int $timezoneOffset = 0;

    #[Assert\NotBlank]
    #[Assert\Length(max: 2048)]
    public string $userAgent = '';

    #[Ignore]
    public string $ip = '';

    #[Ignore]
    public string $acceptHeader = '*/*';

    #[Ignore]
    public function schemeColourDepth(): int
    {
        return \in_array($this->colorDepth, self::COLOUR_DEPTHS, true) ? $this->colorDepth : 24;
    }

    #[Ignore]
    public function schemeTimezone(): string
    {
        return $this->timezoneOffset > 0 ? '+' . $this->timezoneOffset : (string) $this->timezoneOffset;
    }
}
