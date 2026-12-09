<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Secret;

final class Secret implements \Stringable, \JsonSerializable
{
    private const string REDACTED = '[redacted]';

    /**
     * @var \WeakMap<self, string>|null
     */
    private static ?\WeakMap $values = null;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        self::values()[$this] = $value;
    }

    public function reveal(): string
    {
        return self::values()[$this];
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->reveal(), $other->reveal());
    }

    public function __toString(): string
    {
        return self::REDACTED;
    }

    public function jsonSerialize(): string
    {
        return self::REDACTED;
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => self::REDACTED];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A secret cannot be serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A secret cannot be unserialized.');
    }

    /**
     * @param array<mixed> $state
     */
    public static function __set_state(array $state): never
    {
        throw new \LogicException('A secret cannot be rebuilt from an export.');
    }

    private function __clone()
    {
    }

    /**
     * @return \WeakMap<self, string>
     */
    private static function values(): \WeakMap
    {
        return self::$values ??= new \WeakMap();
    }
}
