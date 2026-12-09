<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment\Secret;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Payment\Secret\Secret;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Payment\Secret\SecretsUnavailableException;

class SecretBoxTest extends TestCase
{
    private const string VALUE = 'integration-password-1234';

    public static function key(): string
    {
        return base64_encode(str_repeat('k', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public function testASealedSecretOpensToTheSameValue(): void
    {
        $box = new SecretBox(self::key());

        self::assertSame(self::VALUE, $box->open($box->seal(new Secret(self::VALUE)))->reveal());
    }

    public function testTheSealedFormIsVersionedAndNeverHoldsTheValue(): void
    {
        $sealed = (new SecretBox(self::key()))->seal(new Secret(self::VALUE));

        self::assertStringStartsWith('v1:', $sealed);
        self::assertStringNotContainsString(self::VALUE, $sealed);
        self::assertStringNotContainsString(base64_encode(self::VALUE), $sealed);
    }

    public function testEachSealUsesANewNonce(): void
    {
        $box = new SecretBox(self::key());

        self::assertNotSame($box->seal(new Secret(self::VALUE)), $box->seal(new Secret(self::VALUE)));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unusableKeys(): iterable
    {
        yield 'no key' => [null];
        yield 'an empty key' => [''];
        yield 'a key that is not base64' => ['not base64!'];
        yield 'a key of the wrong length' => [base64_encode('short')];
    }

    #[DataProvider('unusableKeys')]
    public function testAnUnusableKeyFailsOnlyWhenSealing(?string $key): void
    {
        $box = new SecretBox($key);

        $this->expectException(SecretsUnavailableException::class);
        $this->expectExceptionMessage('ECOMMERCE_SECRETS_KEY');

        $box->seal(new Secret(self::VALUE));
    }

    #[DataProvider('unusableKeys')]
    public function testAnUnusableKeyFailsOnlyWhenOpening(?string $key): void
    {
        $sealed = (new SecretBox(self::key()))->seal(new Secret(self::VALUE));
        $box = new SecretBox($key);

        $this->expectException(SecretsUnavailableException::class);

        $box->open($sealed);
    }

    public function testAnotherKeyCannotOpenIt(): void
    {
        $sealed = (new SecretBox(self::key()))->seal(new Secret(self::VALUE));

        $this->expectException(SecretsUnavailableException::class);

        (new SecretBox(base64_encode(str_repeat('x', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES))))->open($sealed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function damaged(): iterable
    {
        yield 'an unknown version' => ['v9:' . base64_encode(str_repeat('a', 64))];
        yield 'no version' => [base64_encode(str_repeat('a', 64))];
        yield 'not base64' => ['v1:***'];
        yield 'too short' => ['v1:' . base64_encode('abc')];
    }

    #[DataProvider('damaged')]
    public function testADamagedValueCannotBeOpened(string $sealed): void
    {
        $this->expectException(SecretsUnavailableException::class);

        (new SecretBox(self::key()))->open($sealed);
    }

    public function testATamperedValueCannotBeOpened(): void
    {
        $box = new SecretBox(self::key());
        $sealed = $box->seal(new Secret(self::VALUE));
        $raw = base64_decode(substr($sealed, 3), true);
        \assert(\is_string($raw));
        $raw[\strlen($raw) - 1] = $raw[\strlen($raw) - 1] ^ "\x01";

        $this->expectException(SecretsUnavailableException::class);

        $box->open('v1:' . base64_encode($raw));
    }

    public function testErrorsNeverNameTheKeyOrTheValue(): void
    {
        $key = base64_encode(str_repeat('z', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $sealed = (new SecretBox(self::key()))->seal(new Secret(self::VALUE));
        try {
            (new SecretBox($key))->open($sealed);
        } catch (SecretsUnavailableException $exception) {
            self::assertStringNotContainsString($key, (string) $exception);
            self::assertStringNotContainsString(self::VALUE, (string) $exception);

            return;
        }
        self::fail('The secret was opened with the wrong key.');
    }

    public function testTheBoxDoesNotShowItsKeyWhenDumped(): void
    {
        $box = new SecretBox(self::key());

        self::assertStringNotContainsString(self::key(), print_r($box, true));
        self::assertStringNotContainsString(self::key(), var_export($box, true));
    }
}
