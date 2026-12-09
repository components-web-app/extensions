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

final readonly class GatewayAction
{
    /**
     * @param array<string, string> $fields
     * @param array<string, mixed>  $data
     */
    private function __construct(
        public GatewayActionType $type,
        public ?string $url = null,
        public array $fields = [],
        public array $data = [],
    ) {
    }

    public static function redirect(string $url): self
    {
        return new self(GatewayActionType::Redirect, self::secure($url));
    }

    /**
     * @param array<string, string> $fields
     */
    public static function challenge(string $url, array $fields): self
    {
        return new self(GatewayActionType::Challenge, self::secure($url), $fields);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function client(array $data): self
    {
        return new self(GatewayActionType::Client, data: $data);
    }

    private static function secure(string $url): string
    {
        if (!str_starts_with($url, 'https://')) {
            throw new \InvalidArgumentException('A payment action can only send the browser to an https:// URL.');
        }

        return $url;
    }
}
