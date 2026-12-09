<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue;

use ApiPlatform\Metadata\ApiResource;
use Doctrine\ORM\Mapping as ORM;
use Silverback\EcommerceBundle\Entity\AbstractProduct;

#[ORM\Entity]
#[ORM\Table(name: 'test_product')]
#[ApiResource]
class Product extends AbstractProduct
{
}
