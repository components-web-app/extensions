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

use ApiPlatform\Metadata\ApiProperty;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Core\AbstractPageData;

/**
 * The site's product page data extends this and is named by the product_class setting. A product with no page of its
 * own has no route and is reachable without one.
 *
 * Not a mapped superclass: Doctrine would add it to the page data discriminator map and join a table it does not have.
 * Its protected properties are mapped on the concrete class instead.
 */
abstract class AbstractProduct extends AbstractPageData
{
    #[ORM\Column(options: ['default' => false])]
    protected bool $active = false;

    #[ORM\Column(options: ['default' => 0])]
    #[ApiProperty(writable: false)]
    protected float $averageRating = 0.0;

    #[ORM\Column(options: ['default' => 0])]
    #[ApiProperty(writable: false)]
    protected int $reviewCount = 0;

    /**
     * @var Collection<int, ProductVariant>
     */
    #[ORM\OneToMany(targetEntity: ProductVariant::class, mappedBy: 'product')]
    #[ApiProperty(readableLink: false, writable: false)]
    protected Collection $variants;

    public function __construct()
    {
        $this->variants = new ArrayCollection();
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getAverageRating(): float
    {
        return $this->averageRating;
    }

    public function getReviewCount(): int
    {
        return $this->reviewCount;
    }

    /**
     * Set from the accepted reviews whenever a review changes.
     */
    public function updateRating(float $averageRating, int $reviewCount): void
    {
        $this->averageRating = $averageRating;
        $this->reviewCount = $reviewCount;
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function getVariants(): Collection
    {
        return $this->variants;
    }
}
