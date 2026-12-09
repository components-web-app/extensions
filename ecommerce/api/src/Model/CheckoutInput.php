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

use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Component\Validator\Constraints as Assert;

final class CheckoutInput
{
    #[Assert\NotNull(message: 'Card payments need a billing address.')]
    #[Assert\Valid]
    public ?BillingAddress $billingAddress = null;

    #[Assert\Length(max: Order::NOTES_MAX_LENGTH, maxMessage: 'Keep your notes to {{ limit }} characters or fewer.', normalizer: 'trim')]
    public ?string $notes = null;
}
