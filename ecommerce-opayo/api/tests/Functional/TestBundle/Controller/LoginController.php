<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Controller;

use Symfony\Component\HttpFoundation\Response;

final class LoginController
{
    public function __invoke(): Response
    {
        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
