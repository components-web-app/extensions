<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

final class UnknownGatewayException extends \InvalidArgumentException
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No payment gateway named "%s" is installed.', $name));
    }
}
