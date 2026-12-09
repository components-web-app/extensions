<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Cwa;

use ApiPlatform\Metadata\ApiResource;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Core\AbstractComponent;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Places one section of the customer's account on a CWA page. The front end's EcommerceAccount component renders it.
 */
#[ApiResource(mercure: true)]
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_account_component')]
class EcommerceAccount extends AbstractComponent
{
    public const array SECTIONS = ['dashboard', 'profile', 'password', 'addresses', 'orders'];

    #[ORM\Column(length: 32, options: ['default' => 'dashboard'])]
    #[Assert\Choice(choices: self::SECTIONS, message: 'Use dashboard, profile, password, addresses or orders.')]
    public string $section = 'dashboard';
}
