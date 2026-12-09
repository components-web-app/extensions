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

final readonly class SecretBox
{
    public const string VERSION = 'v1';

    private ?Secret $key;

    public function __construct(#[\SensitiveParameter] ?string $key)
    {
        $this->key = null === $key || '' === $key ? null : new Secret($key);
    }

    public function seal(#[\SensitiveParameter] Secret $secret): string
    {
        $key = $this->key();
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        try {
            return self::VERSION . ':' . base64_encode($nonce . sodium_crypto_secretbox($secret->reveal(), $nonce, $key));
        } finally {
            sodium_memzero($key);
        }
    }

    public function open(string $sealed): Secret
    {
        $prefix = self::VERSION . ':';
        $raw = str_starts_with($sealed, $prefix) ? base64_decode(substr($sealed, \strlen($prefix)), true) : false;
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new SecretsUnavailableException('A stored payment gateway secret is not in a form this version can read.');
        }
        $key = $this->key();
        try {
            $value = sodium_crypto_secretbox_open(substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        } finally {
            sodium_memzero($key);
        }
        if (false === $value) {
            throw new SecretsUnavailableException('A stored payment gateway secret could not be decrypted: ECOMMERCE_SECRETS_KEY is not the key it was saved with.');
        }

        return new Secret($value);
    }

    private function key(): string
    {
        if (null === $this->key) {
            throw new SecretsUnavailableException('ECOMMERCE_SECRETS_KEY is not set, so payment gateway secrets cannot be saved or read. Set it to a base64 32-byte key, such as from: php -r "echo base64_encode(random_bytes(32));"');
        }
        $key = base64_decode($this->key->reveal(), true);
        if (false === $key || \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new SecretsUnavailableException('ECOMMERCE_SECRETS_KEY must be a base64 32-byte key.');
        }

        return $key;
    }
}
