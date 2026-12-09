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

/**
 * Places the basket on a CWA page. The front end's EcommerceBasket component renders it.
 */
#[ApiResource(mercure: true)]
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_basket_component')]
class EcommerceBasket extends AbstractComponent
{
}
