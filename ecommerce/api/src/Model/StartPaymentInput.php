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

use Symfony\Component\Validator\Constraints as Assert;

final class StartPaymentInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    public string $method = '';

    /**
     * @var array<string, mixed>
     */
    public array $payload = [];

    #[Assert\Valid]
    public ?BrowserData $browser = null;

    public bool $immediateAccessConsent = false;

    public bool $termsAccepted = false;
}
