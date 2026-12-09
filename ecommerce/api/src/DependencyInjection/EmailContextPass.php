<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\DependencyInjection;

use Silverback\ApiComponentsBundle\Helper\User\UserMailer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives the shop's emails the site name and logo the API Components Bundle's own emails have.
 */
final class EmailContextPass implements CompilerPassInterface
{
    public const string PARAMETER = 'silverback_ecommerce.emails.context';

    public function process(ContainerBuilder $container): void
    {
        $container->setParameter(self::PARAMETER, $container->findDefinition(UserMailer::class)->getArgument('$context'));
    }
}
