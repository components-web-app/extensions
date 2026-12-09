<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Controller;

use Silverback\EcommerceBundle\Payment\ApplePayDomainAssociation;
use Symfony\Component\HttpFoundation\Response;

final readonly class ApplePayDomainAssociationController
{
    public const string ROUTE = 'silverback_ecommerce_apple_pay_domain_association';
    public const int MAX_AGE = 300;

    public function __construct(private ApplePayDomainAssociation $association)
    {
    }

    public function __invoke(): Response
    {
        $contents = $this->association->contents();
        $response = null === $contents
            ? new Response('Not Found', Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/plain; charset=UTF-8'])
            : new Response($contents, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);
        $response->setSharedMaxAge(self::MAX_AGE);

        return $response;
    }
}
