<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order_sequence')]
class OrderSequence
{
    public const string ORDERS = 'order';

    #[ORM\Column]
    private int $last = 0;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 32)]
        private string $name,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function next(): int
    {
        return ++$this->last;
    }

    public function getLast(): int
    {
        return $this->last;
    }
}
