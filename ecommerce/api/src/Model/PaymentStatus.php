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

enum PaymentStatus: string
{
    case New = 'new';
    case Pending = 'pending';
    case Challenge = 'challenge';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Abandoned = 'abandoned';

    public const string WORKFLOW = 'ecommerce_payment';
    public const string SUBMIT = 'submit';
    public const string CHALLENGE = 'challenge';
    public const string SUCCEED = 'succeed';
    public const string FAIL = 'fail';
    public const string REFUND = 'refund';
    public const string ABANDON = 'abandon';

    /**
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return [self::New, self::Pending, self::Challenge];
    }

    public function isInFlight(): bool
    {
        return \in_array($this, self::inFlight(), true);
    }
}
