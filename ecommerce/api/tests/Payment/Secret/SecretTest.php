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

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Payment\Secret\Secret;

class SecretTest extends TestCase
{
    private const string VALUE = 'integration-password-1234';

    public function testRevealReturnsTheValue(): void
    {
        self::assertSame(self::VALUE, (new Secret(self::VALUE))->reveal());
    }

    public function testItIsRedactedWhenCastToAString(): void
    {
        self::assertSame('[redacted]', (string) new Secret(self::VALUE));
        self::assertStringNotContainsString(self::VALUE, 'key: ' . new Secret(self::VALUE));
    }

    public function testItIsRedactedWhenDumped(): void
    {
        $secret = new Secret(self::VALUE);
        ob_start();
        var_dump($secret);
        $dump = (string) ob_get_clean();

        foreach ([$dump, print_r($secret, true), var_export($secret, true), print_r(['nested' => [$secret]], true)] as $output) {
            self::assertStringNotContainsString(self::VALUE, $output);
        }
    }

    public function testItIsRedactedInJson(): void
    {
        self::assertSame('{"key":"[redacted]"}', json_encode(['key' => new Secret(self::VALUE)], \JSON_THROW_ON_ERROR));
    }

    public function testItCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new Secret(self::VALUE));
    }

    public function testItCannotBeUnserialized(): void
    {
        $this->expectException(\LogicException::class);

        unserialize(\sprintf('O:%d:"%s":0:{}', \strlen(Secret::class), Secret::class));
    }

    public function testItCannotBeRebuiltFromAnExport(): void
    {
        $this->expectException(\LogicException::class);

        Secret::__set_state(['value' => self::VALUE]);
    }

    public function testItCannotBeCloned(): void
    {
        $this->expectException(\Error::class);

        $secret = new Secret(self::VALUE);
        $copy = clone $secret;
        $copy->reveal();
    }

    public function testAStackTraceThroughASensitiveParameterDoesNotShowIt(): void
    {
        $thrower = static function (#[\SensitiveParameter] Secret $secret): never {
            throw new \RuntimeException('Refused with ' . $secret);
        };
        try {
            $thrower(new Secret(self::VALUE));
        } catch (\RuntimeException $exception) {
            self::assertStringNotContainsString(self::VALUE, $exception->getMessage());
            self::assertStringNotContainsString(self::VALUE, (string) $exception);
            self::assertStringNotContainsString(self::VALUE, print_r($exception->getTrace()[0]['args'] ?? [], true));

            return;
        }
        self::fail('The closure did not throw.');
    }

    public function testEqualValuesCompareInConstantTime(): void
    {
        self::assertTrue((new Secret(self::VALUE))->equals(new Secret(self::VALUE)));
        self::assertFalse((new Secret(self::VALUE))->equals(new Secret('other')));
    }
}
