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

use Silverback\EcommerceBundle\Model\PaymentMethodKind;

final readonly class GatewayConfigField
{
    public const string STRING = 'string';
    public const string BOOL = 'bool';
    public const string INT = 'int';
    public const string TEXT = 'text';

    public string $label;

    /**
     * @param list<PaymentMethodKind> $kinds
     */
    public function __construct(
        public string $name,
        public string $type = self::STRING,
        public bool $required = false,
        public bool $secret = false,
        public bool $public = false,
        ?string $label = null,
        public array $kinds = [],
    ) {
        if (1 !== preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a gateway setting name: use letters, digits and underscores, starting with a letter.', $name));
        }
        if (!\in_array($type, [self::STRING, self::BOOL, self::INT, self::TEXT], true)) {
            throw new \InvalidArgumentException(\sprintf('The gateway setting %s has an unknown type "%s".', $name, $type));
        }
        if ($secret && ($public || self::STRING !== $type)) {
            throw new \InvalidArgumentException(\sprintf('The gateway setting %s is secret, so it must be a string and cannot be public.', $name));
        }
        $this->label = $label ?? $name;
    }

    public function accepts(mixed $value): bool
    {
        return match ($this->type) {
            self::STRING, self::TEXT => \is_string($value),
            self::BOOL => \is_bool($value),
            self::INT => \is_int($value),
        };
    }

    public function appliesTo(?PaymentMethodKind $kind): bool
    {
        return [] === $this->kinds || \in_array($kind, $this->kinds, true);
    }
}
