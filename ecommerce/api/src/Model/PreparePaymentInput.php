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

final class PreparePaymentInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    public string $method = '';

    #[Assert\Length(max: 100)]
    #[Assert\Hostname]
    public ?string $domain = null;
}
