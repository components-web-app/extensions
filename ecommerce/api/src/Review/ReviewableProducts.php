<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Review;

use Silverback\EcommerceBundle\Catalogue\ProductLinksInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Payment\AppOrigin;

/**
 * The products of an order's lines that still exist, once each, with their page and image as absolute URLs.
 */
final readonly class ReviewableProducts
{
    public function __construct(private ProductLinksInterface $links, private AppOrigin $appOrigin)
    {
    }

    /**
     * @return list<array{title: string, url: ?string, imageUrl: ?string}>
     */
    public function of(Order $order): array
    {
        $products = [];
        foreach ($order->getLines() as $line) {
            $variant = $line->getVariant();
            $product = $variant?->getProduct();
            if (null === $variant || null === $product || isset($products[spl_object_id($product)])) {
                continue;
            }
            $products[spl_object_id($product)] = [
                'title' => (string) $product->getTitle(),
                'url' => $this->absolute($this->links->pageUrl($variant)),
                'imageUrl' => $this->absolute($this->links->imageUrl($variant)),
            ];
        }

        return array_values($products);
    }

    private function absolute(?string $url): ?string
    {
        return null !== $url && str_starts_with($url, '/') && !str_starts_with($url, '//') ? $this->appOrigin->value() . $url : $url;
    }
}
