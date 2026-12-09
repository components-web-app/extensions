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

use Silverback\EcommerceBundle\Payment\Secret\Secret;

final readonly class GatewayConfig implements \JsonSerializable
{
    /**
     * @param array<string, string|int|bool|Secret|null> $values
     */
    public function __construct(private array $values = [])
    {
    }

    /**
     * @return array<string, string|int|bool|Secret|null>
     */
    public function values(): array
    {
        return $this->values;
    }

    public function string(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function bool(string $name): bool
    {
        return true === ($this->values[$name] ?? null);
    }

    public function int(string $name): ?int
    {
        $value = $this->values[$name] ?? null;

        return \is_int($value) ? $value : null;
    }

    public function secret(string $name): ?Secret
    {
        $value = $this->values[$name] ?? null;

        return $value instanceof Secret ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
