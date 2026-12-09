<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment\Gateway;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;

class GatewayConfigFieldTest extends TestCase
{
    public function testAFieldDefaultsToAnOptionalPrivateStringLabelledByItsName(): void
    {
        $field = new GatewayConfigField('vendorName');

        self::assertSame(['vendorName', 'string', false, false, false, 'vendorName', []], [$field->name, $field->type, $field->required, $field->secret, $field->public, $field->label, $field->kinds]);
    }

    public function testAFieldWithoutKindsAppliesToEveryKindAndOneWithKindsOnlyToThose(): void
    {
        $everyKind = new GatewayConfigField('vendorName');
        $googlePay = new GatewayConfigField('gatewayMerchantId', kinds: [PaymentMethodKind::GooglePay]);

        self::assertSame([true, true, true], [$everyKind->appliesTo(PaymentMethodKind::Card), $everyKind->appliesTo(PaymentMethodKind::GooglePay), $everyKind->appliesTo(null)]);
        self::assertSame([false, true, false], [$googlePay->appliesTo(PaymentMethodKind::Card), $googlePay->appliesTo(PaymentMethodKind::GooglePay), $googlePay->appliesTo(null)]);
    }

    public function testASecretCannotBeText(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GatewayConfigField('certificate', GatewayConfigField::TEXT, secret: true);
    }

    /**
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function invalidFields(): iterable
    {
        yield 'a name with a dot' => ['vendor.name', GatewayConfigField::STRING, false, false];
        yield 'an empty name' => ['', GatewayConfigField::STRING, false, false];
        yield 'an unknown type' => ['vendorName', 'float', false, false];
        yield 'a secret that is public' => ['apiKey', GatewayConfigField::STRING, true, true];
        yield 'a secret that is not a string' => ['apiKey', GatewayConfigField::BOOL, true, false];
    }

    #[DataProvider('invalidFields')]
    public function testAnInvalidFieldIsRefused(string $name, string $type, bool $secret, bool $public): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GatewayConfigField($name, $type, secret: $secret, public: $public);
    }

    /**
     * @return iterable<string, array{string, mixed, bool}>
     */
    public static function values(): iterable
    {
        yield 'a string for a string' => [GatewayConfigField::STRING, 'x', true];
        yield 'an int for a string' => [GatewayConfigField::STRING, 1, false];
        yield 'a bool for a bool' => [GatewayConfigField::BOOL, false, true];
        yield 'a string for a bool' => [GatewayConfigField::BOOL, 'true', false];
        yield 'an int for an int' => [GatewayConfigField::INT, 3, true];
        yield 'a float for an int' => [GatewayConfigField::INT, 3.0, false];
        yield 'an array for a string' => [GatewayConfigField::STRING, ['x'], false];
        yield 'a string for a text' => [GatewayConfigField::TEXT, "line one\nline two", true];
        yield 'an int for a text' => [GatewayConfigField::TEXT, 1, false];
    }

    #[DataProvider('values')]
    public function testItAcceptsOnlyValuesOfItsType(string $type, mixed $value, bool $accepted): void
    {
        self::assertSame($accepted, (new GatewayConfigField('field', $type))->accepts($value));
    }
}
