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

enum PaymentMethodKind: string
{
    case Card = 'card';
    case PayPal = 'paypal';
    case ApplePay = 'apple_pay';
    case GooglePay = 'google_pay';
    case Offline = 'offline';
}
