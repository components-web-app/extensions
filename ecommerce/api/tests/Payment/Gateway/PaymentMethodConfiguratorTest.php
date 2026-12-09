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

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Payment\Secret\SecretsUnavailableException;
use Silverback\EcommerceBundle\Tests\Payment\Secret\SecretBoxTest;

class PaymentMethodConfiguratorTest extends TestCase
{
    public function testAValidConfigHasNoViolationsAndSealsItsSecrets(): void
    {
        $method = self::method(['vendorName' => 'shop', 'sandbox' => true, 'apiKey' => 'k-123']);
        $configurator = self::configurator();

        self::assertSame([], $configurator->violations($method));
        $configurator->apply($method);

        self::assertSame(['vendorName' => 'shop', 'sandbox' => true], $method->getStoredConfig());
        self::assertSame(['apiKey'], array_keys($method->getSealedSecrets()));
        self::assertStringNotContainsString('k-123', json_encode($method->getSealedSecrets(), \JSON_THROW_ON_ERROR));
        self::assertNull($method->getPendingConfig());
        self::assertSame('k-123', $configurator->open($method)->secret('apiKey')?->reveal());
        self::assertSame(['shop', true], [$configurator->open($method)->string('vendorName'), $configurator->open($method)->bool('sandbox')]);
    }

    public function testUnknownKeysMissingRequiredFieldsAndWrongTypesAreEachAViolation(): void
    {
        $method = self::method(['sandbox' => 'yes', 'colour' => 'red']);

        self::assertSame([
            ['path' => 'gatewayConfig.sandbox', 'message' => 'This value should be of type bool.'],
            ['path' => 'gatewayConfig.colour', 'message' => 'colour is not a setting of the Stub gateway.'],
            ['path' => 'gatewayConfig.vendorName', 'message' => 'This value should not be blank.'],
            ['path' => 'gatewayConfig.apiKey', 'message' => 'This value should not be blank.'],
        ], self::configurator()->violations($method));
    }

    public function testAnEmptyStringDoesNotFillARequiredField(): void
    {
        self::assertSame(
            [['path' => 'gatewayConfig.vendorName', 'message' => 'This value should not be blank.']],
            self::configurator()->violations(self::method(['vendorName' => '', 'apiKey' => 'k'])),
        );
    }

    public function testAnUnknownGatewayOrKindIsAViolation(): void
    {
        $unknown = new PaymentMethod();
        $unknown->setGatewayFactory('missing');
        $unsupported = self::method(['vendorName' => 'shop', 'apiKey' => 'k']);
        $unsupported->setKind(PaymentMethodKind::PayPal);

        self::assertSame([['path' => 'gatewayFactory', 'message' => 'No payment gateway named "missing" is installed.']], self::configurator()->violations($unknown));
        self::assertSame([['path' => 'kind', 'message' => 'The Stub gateway does not take paypal payments.']], self::configurator()->violations($unsupported));
    }

    public function testOmittingAFieldKeepsItsStoredValueAndNullClearsIt(): void
    {
        $method = self::method(['vendorName' => 'shop', 'sandbox' => true, 'apiKey' => 'k-123', 'webhookSecret' => 'w-456']);
        $configurator = self::configurator();
        $configurator->apply($method);
        $sealed = $method->getSealedSecrets();

        $method->setGatewayConfig(['sandbox' => null, 'webhookSecret' => null]);
        self::assertSame([], $configurator->violations($method));
        $configurator->apply($method);

        self::assertSame(['vendorName' => 'shop'], $method->getStoredConfig());
        self::assertSame(['apiKey' => $sealed['apiKey']], $method->getSealedSecrets());
    }

    public function testNullCannotClearARequiredField(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k-123']);
        $configurator = self::configurator();
        $configurator->apply($method);

        $method->setGatewayConfig(['apiKey' => null, 'vendorName' => null]);

        self::assertSame([
            ['path' => 'gatewayConfig.vendorName', 'message' => 'This value should not be blank.'],
            ['path' => 'gatewayConfig.apiKey', 'message' => 'This value should not be blank.'],
        ], $configurator->violations($method));
    }

    public function testChangingTheGatewayDropsTheOldGatewaysSettings(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k-123']);
        $configurator = self::configurator();
        $configurator->apply($method);

        $method->setGatewayFactory('plain');

        self::assertSame([], $configurator->violations($method));
        $configurator->apply($method);
        self::assertSame([[], []], [$method->getStoredConfig(), $method->getSealedSecrets()]);
    }

    public function testTheAdminViewShowsSettingsAndOnlyWhetherEachSecretIsSet(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k-123']);
        $configurator = self::configurator();
        $configurator->apply($method);

        self::assertSame(['vendorName' => 'shop', 'sandbox' => null, 'apiKey' => ['set' => true], 'webhookSecret' => ['set' => false]], $configurator->adminView($method));
        self::assertSame(['sandbox' => null], $configurator->publicView($method));
    }

    public function testViewsOfAMethodWhoseGatewayIsNotInstalledAreEmpty(): void
    {
        $method = new PaymentMethod();
        $method->setGatewayFactory('missing');

        self::assertSame([[], []], [self::configurator()->adminView($method), self::configurator()->publicView($method)]);
    }

    public function testSettingsWithoutSecretsNeedNoKey(): void
    {
        $method = new PaymentMethod();
        $method->setGatewayFactory('plain');
        $method->setGatewayConfig([]);
        $configurator = new PaymentMethodConfigurator(self::registry(), new SecretBox(null));

        $configurator->apply($method);

        self::assertSame([], $configurator->open($method)->values());
    }

    public function testWritingASecretWithoutAKeyFailsLoudly(): void
    {
        $this->expectException(SecretsUnavailableException::class);

        (new PaymentMethodConfigurator(self::registry(), new SecretBox(null)))->apply(self::method(['vendorName' => 'shop', 'apiKey' => 'k-123']));
    }

    public function testReadingASecretWithoutAKeyFailsLoudly(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k-123']);
        self::configurator()->apply($method);

        $this->expectException(SecretsUnavailableException::class);

        (new PaymentMethodConfigurator(self::registry(), new SecretBox(null)))->open($method);
    }

    public function testASettingForAnotherKindIsRefusedAndHiddenFromTheViews(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k', 'walletId' => 'w-1']);

        self::assertSame([['path' => 'gatewayConfig.walletId', 'message' => 'walletId is not a setting of the Stub gateway for card payments.']], self::configurator()->violations($method));

        $method->setKind(PaymentMethodKind::GooglePay);
        self::assertSame([], self::configurator()->violations($method));
        self::configurator()->apply($method);
        self::assertSame(['vendorName' => 'shop', 'sandbox' => null, 'apiKey' => ['set' => true], 'webhookSecret' => ['set' => false], 'walletId' => 'w-1'], self::configurator()->adminView($method));
        self::assertSame(['sandbox' => null, 'walletId' => 'w-1'], self::configurator()->publicView($method));
    }

    public function testChangingTheKindDropsTheSettingsOfTheOldKindOnTheNextSave(): void
    {
        $method = self::method(['vendorName' => 'shop', 'apiKey' => 'k', 'walletId' => 'w-1']);
        $method->setKind(PaymentMethodKind::GooglePay);
        self::configurator()->apply($method);

        $method->setKind(PaymentMethodKind::Card);
        $method->setGatewayConfig([]);
        self::configurator()->apply($method);

        self::assertSame(['vendorName' => 'shop'], $method->getStoredConfig());
        self::assertSame(['vendorName' => 'shop', 'sandbox' => null, 'apiKey' => ['set' => true], 'webhookSecret' => ['set' => false]], self::configurator()->adminView($method));
    }

    public function testARequiredSettingForAnotherKindIsNotRequired(): void
    {
        $registry = new GatewayRegistry([new StubGatewayFactory('stub', [new GatewayConfigField('walletId', required: true, kinds: [PaymentMethodKind::GooglePay])], [PaymentMethodKind::Card, PaymentMethodKind::GooglePay])]);
        $configurator = new PaymentMethodConfigurator($registry, new SecretBox(SecretBoxTest::key()));
        $card = self::method([]);
        $googlePay = self::method([]);
        $googlePay->setKind(PaymentMethodKind::GooglePay);

        self::assertSame([[], [['path' => 'gatewayConfig.walletId', 'message' => 'This value should not be blank.']]], [$configurator->violations($card), $configurator->violations($googlePay)]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function method(array $config): PaymentMethod
    {
        $method = new PaymentMethod();
        $method->setGatewayFactory('stub');
        $method->setKind(PaymentMethodKind::Card);
        $method->setGatewayConfig($config);

        return $method;
    }

    private static function configurator(): PaymentMethodConfigurator
    {
        return new PaymentMethodConfigurator(self::registry(), new SecretBox(SecretBoxTest::key()));
    }

    private static function registry(): GatewayRegistry
    {
        return new GatewayRegistry([
            new StubGatewayFactory('stub', [
                new GatewayConfigField('vendorName', required: true),
                new GatewayConfigField('sandbox', GatewayConfigField::BOOL, public: true),
                new GatewayConfigField('apiKey', required: true, secret: true),
                new GatewayConfigField('webhookSecret', secret: true),
                new GatewayConfigField('walletId', public: true, kinds: [PaymentMethodKind::GooglePay]),
            ], [PaymentMethodKind::Card, PaymentMethodKind::GooglePay]),
            new StubGatewayFactory('plain'),
        ]);
    }
}
