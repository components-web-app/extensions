<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class GatewayRegistry
{
    /**
     * @var array<string, GatewayFactoryInterface>
     */
    private array $factories;

    /**
     * @param iterable<GatewayFactoryInterface> $factories
     */
    public function __construct(#[AutowireIterator(GatewayFactoryInterface::TAG)] iterable $factories)
    {
        $byName = [];
        foreach ($factories as $factory) {
            $name = $factory->getName();
            if (isset($byName[$name])) {
                throw new \LogicException(\sprintf('Two payment gateway factories are named "%s": %s and %s.', $name, $byName[$name]::class, $factory::class));
            }
            $byName[$name] = $factory;
        }
        $this->factories = $byName;
    }

    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    public function get(string $name): GatewayFactoryInterface
    {
        return $this->factories[$name] ?? throw UnknownGatewayException::named($name);
    }

    /**
     * @return list<GatewayFactoryInterface>
     */
    public function all(): array
    {
        return array_values($this->factories);
    }
}
