<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Checkout;

use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the customer must agree to before paying for an order, as the shop configures it.
 */
final readonly class CheckoutAgreements
{
    public function __construct(
        #[Autowire(param: 'silverback_ecommerce.checkout.require_terms_acceptance')]
        private bool $requireTermsAcceptance,
        #[Autowire(param: 'silverback_ecommerce.checkout.require_immediate_access_consent')]
        private bool $requireImmediateAccessConsent,
    ) {
    }

    public function termsAcceptanceRequired(Order $order): bool
    {
        return $this->requireTermsAcceptance;
    }

    public function immediateAccessConsentRequired(Order $order): bool
    {
        return $this->requireImmediateAccessConsent && $order->hasDownloads();
    }
}
