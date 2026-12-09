<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Payment;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceOpayoBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ConfigurePaymentMethodCommandTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['TEST_OPAYO_KEY'], $_SERVER['TEST_OPAYO_PASSWORD'], $_SERVER['TEST_APPLE_PAY_FILE']);
        parent::tearDown();
    }

    public function testItCreatesAMethodWithSettingsAndSecretsReadFromTheEnvironment(): void
    {
        static::bootKernel();
        $_SERVER['TEST_OPAYO_KEY'] = 'env-key';
        $_SERVER['TEST_OPAYO_PASSWORD'] = 'env-password';

        $tester = self::configure(['code' => 'live-card', '--gateway' => 'opayo', '--kind' => 'card', '--name' => 'Card', '--position' => '3', '--config' => ['vendorName=shop', 'sandbox=false'], '--secret-env' => ['integrationKey=TEST_OPAYO_KEY', 'integrationPassword=TEST_OPAYO_PASSWORD']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $method = self::paymentMethod('live-card');
        self::assertSame(['Card', 'opayo', PaymentMethodKind::Card, 3, true], [$method->getName(), $method->getGatewayFactory(), $method->getKind(), $method->getPosition(), $method->isEnabled()]);
        $config = self::configurator()->open($method);
        self::assertSame(['shop', false, 'env-key', 'env-password'], [$config->string('vendorName'), $config->bool('sandbox'), $config->secret('integrationKey')?->reveal(), $config->secret('integrationPassword')?->reveal()]);
        foreach (['env-key', 'env-password'] as $secret) {
            self::assertStringNotContainsString($secret, $tester->getDisplay());
            self::assertStringNotContainsString($secret, self::logText());
        }
        self::assertStringContainsString('Created the payment method live-card.', $tester->getDisplay());
    }

    public function testRunningItAgainUpdatesTheMethodAndKeepsSecretsItIsNotGiven(): void
    {
        static::bootKernel();

        $tester = self::configure(['code' => self::OPAYO_CARD, '--gateway' => 'opayo', '--kind' => 'card', '--name' => 'Credit or debit card', '--disable' => true, '--config' => ['vendorName=renamed']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Updated the payment method card.', $tester->getDisplay());
        $method = self::paymentMethod(self::OPAYO_CARD);
        $config = self::configurator()->open($method);
        self::assertSame(['Credit or debit card', false, 'renamed', 'test-integration-password', 0], [$method->getName(), $method->isEnabled(), $config->string('vendorName'), $config->secret('integrationPassword')?->reveal(), $method->getPosition()]);
    }

    public function testKeepingDetailsChangesOnlyTheSettingsOfAnExistingMethod(): void
    {
        static::bootKernel();
        $_SERVER['TEST_OPAYO_KEY'] = 'rotated-key';
        $_SERVER['TEST_OPAYO_PASSWORD'] = 'test-integration-password';
        $options = ['--gateway' => 'opayo', '--kind' => 'card', '--name' => 'Deploy name', '--position' => '7', '--keep-details' => true, '--config' => ['sandbox=false'], '--secret-env' => ['vendorName=TEST_OPAYO_KEY', 'integrationKey=TEST_OPAYO_KEY', 'integrationPassword=TEST_OPAYO_PASSWORD']];

        $existing = self::configure(['code' => self::OPAYO_CARD] + $options);
        $created = self::configure(['code' => 'new-card'] + $options);

        self::assertSame([Command::SUCCESS, Command::SUCCESS], [$existing->getStatusCode(), $created->getStatusCode()]);
        $method = self::paymentMethod(self::OPAYO_CARD);
        $config = self::configurator()->open($method);
        self::assertSame(['Card', 0, false, 'rotated-key', 'rotated-key', 'test-integration-password'], [$method->getName(), $method->getPosition(), $config->bool('sandbox'), $config->string('vendorName'), $config->secret('integrationKey')?->reveal(), $config->secret('integrationPassword')?->reveal()]);
        $new = self::paymentMethod('new-card');
        self::assertSame(['Deploy name', 7], [$new->getName(), $new->getPosition()]);
        self::assertStringNotContainsString('rotated-key', $existing->getDisplay() . $created->getDisplay());
    }

    public function testAnInvalidMethodIsRefusedWithEachProblemAndNothingIsSaved(): void
    {
        static::bootKernel();

        $tester = self::configure(['code' => 'bad', '--gateway' => 'opayo', '--kind' => 'offline', '--name' => 'Bad', '--config' => ['sandbox=maybe', 'colour=red']]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        foreach (['kind: The Opayo Pi gateway does not take offline payments.', 'gatewayConfig.sandbox: This value should be of type bool.', 'gatewayConfig.colour: colour is not a setting of the Opayo Pi gateway.', 'gatewayConfig.vendorName: This value should not be blank.'] as $problem) {
            self::assertStringContainsString($problem, (string) $display);
        }
        self::assertNull(self::entityManager()->getRepository(\Silverback\EcommerceBundle\Entity\PaymentMethod::class)->findOneBy(['code' => 'bad']));
    }

    public function testAMissingSecretVariableOrAMalformedOptionIsRefusedBeforeAnythingIsSaved(): void
    {
        static::bootKernel();

        $missing = self::configure(['code' => 'x', '--gateway' => 'opayo', '--kind' => 'card', '--name' => 'X', '--secret-env' => ['integrationKey=TEST_NOT_SET']]);
        $malformed = self::configure(['code' => 'x', '--gateway' => 'opayo', '--kind' => 'card', '--name' => 'X', '--config' => ['vendorName']]);
        $kind = self::configure(['code' => 'x', '--gateway' => 'opayo', '--kind' => 'cheque', '--name' => 'X']);

        self::assertSame([Command::INVALID, Command::INVALID, Command::INVALID], [$missing->getStatusCode(), $malformed->getStatusCode(), $kind->getStatusCode()]);
        self::assertStringContainsString('The environment variable TEST_NOT_SET is not set.', $missing->getDisplay());
        self::assertStringContainsString('Give each --config as name=value.', $malformed->getDisplay());
        self::assertStringContainsString('cheque is not a payment method kind.', $kind->getDisplay());
    }

    public function testItConfiguresApplePayWithTheDomainFileReadFromTheEnvironment(): void
    {
        static::bootKernel();
        $_SERVER['TEST_OPAYO_KEY'] = 'env-key';
        $_SERVER['TEST_APPLE_PAY_FILE'] = "7B2270737049\n6422";

        $tester = self::configure(['code' => 'apple_pay', '--gateway' => 'opayo', '--kind' => 'apple_pay', '--name' => 'Apple Pay', '--config' => ['vendorName=shop', 'sandbox=false', 'integrationPassword=pw'], '--secret-env' => ['integrationKey=TEST_OPAYO_KEY', 'applePayDomainAssociation=TEST_APPLE_PAY_FILE']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $method = self::paymentMethod('apple_pay');
        self::assertSame(PaymentMethodKind::ApplePay, $method->getKind());
        self::assertSame("7B2270737049\n6422", self::configurator()->open($method)->string('applePayDomainAssociation'));
        self::assertStringNotContainsString('7B2270737049', $tester->getDisplay());
    }

    public function testItConfiguresGooglePayAndNeedsGooglesMerchantIdInProduction(): void
    {
        static::bootKernel();
        $_SERVER['TEST_OPAYO_KEY'] = 'env-key';
        $options = ['--gateway' => 'opayo', '--kind' => 'google_pay', '--name' => 'Google Pay', '--secret-env' => ['integrationKey=TEST_OPAYO_KEY']];
        $config = ['vendorName=shop', 'integrationPassword=pw', 'googlePayGatewayMerchantId=01234567890123456789'];

        $sandbox = self::configure(['code' => 'google_pay', '--config' => [...$config, 'sandbox=true']] + $options);
        $live = self::configure(['code' => 'google_pay_live', '--config' => [...$config, 'sandbox=false']] + $options);
        $production = self::configure(['code' => 'google_pay_production', '--config' => [...$config, 'sandbox=false', 'googlePayMerchantId=BCR2DN4T000000']] + $options);

        self::assertSame([Command::SUCCESS, Command::INVALID, Command::SUCCESS], [$sandbox->getStatusCode(), $live->getStatusCode(), $production->getStatusCode()]);
        self::assertStringContainsString('gatewayConfig.googlePayMerchantId: This value should not be blank.', (string) preg_replace('/\s+/', ' ', $live->getDisplay()));
        self::assertNull(self::entityManager()->getRepository(\Silverback\EcommerceBundle\Entity\PaymentMethod::class)->findOneBy(['code' => 'google_pay_live']));
        $config = self::configurator()->open(self::paymentMethod('google_pay_production'));
        self::assertSame(['01234567890123456789', 'BCR2DN4T000000'], [$config->string('googlePayGatewayMerchantId'), $config->string('googlePayMerchantId')]);
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function configure(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('ecommerce:payment-method:configure'));
        $tester->execute($input);

        return $tester;
    }

    private static function configurator(): PaymentMethodConfigurator
    {
        $configurator = static::getContainer()->get(PaymentMethodConfigurator::class);
        \assert($configurator instanceof PaymentMethodConfigurator);

        return $configurator;
    }
}
