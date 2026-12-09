<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Silverback\EcommerceBundle\Basket\BasketOwner;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<BasketLine>
 */
final readonly class BasketLinePostProvider implements ProviderInterface
{
    public function __construct(private BasketOwner $owner)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BasketLine
    {
        $id = $uriVariables['basketId'] ?? null;
        if (\is_string($id) && Uuid::isValid($id)) {
            $id = Uuid::fromString($id);
        }

        $basket = $id instanceof UuidInterface ? $this->owner->find($id) : null;
        if (null === $basket) {
            throw new NotFoundHttpException('Not Found');
        }

        return new BasketLine($basket);
    }
}
