<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use Doctrine\ORM\Mapping as ORM;
use Silverback\EcommerceBundle\Entity\AbstractProduct;

#[ORM\Entity]
#[ApiResource]
class ProductPageData extends AbstractProduct
{
}
