<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ConfigurePaymentMethodCommandTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['TEST_FAKE_KEY'], $_SERVER['TEST_FAKE_SECRET'], $_SERVER['TEST_APPLE_PAY_FILE']);
        parent::tearDown();
    }

    public function testItCreatesAMethodWithSettingsAndSecretsReadFromTheEnvironment(): void
    {
        static::bootKernel();
        $_SERVER['TEST_FAKE_KEY'] = 'env-key';
        $_SERVER['TEST_FAKE_SECRET'] = 'env-secret';

        $tester = self::configure(['code' => 'live-card', '--gateway' => 'fake', '--kind' => 'card', '--name' => 'Card', '--position' => '3', '--config' => ['merchantId=shop', 'sandbox=false'], '--secret-env' => ['apiKey=TEST_FAKE_KEY', 'webhookSecret=TEST_FAKE_SECRET']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $method = self::paymentMethod('live-card');
        self::assertSame(['Card', 'fake', PaymentMethodKind::Card, 3, true], [$method->getName(), $method->getGatewayFactory(), $method->getKind(), $method->getPosition(), $method->isEnabled()]);
        $config = self::configurator()->open($method);
        self::assertSame(['shop', false, 'env-key', 'env-secret'], [$config->string('merchantId'), $config->bool('sandbox'), $config->secret('apiKey')?->reveal(), $config->secret('webhookSecret')?->reveal()]);
        foreach (['env-key', 'env-secret'] as $secret) {
            self::assertStringNotContainsString($secret, $tester->getDisplay());
            self::assertStringNotContainsString($secret, self::logText());
        }
        self::assertStringContainsString('Created the payment method live-card.', $tester->getDisplay());
    }

    public function testRunningItAgainUpdatesTheMethodAndKeepsSecretsItIsNotGiven(): void
    {
        static::bootKernel();

        $tester = self::configure(['code' => self::SEEDED_CARD, '--gateway' => 'fake', '--kind' => 'card', '--name' => 'Credit or debit card', '--disable' => true, '--config' => ['merchantId=renamed']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Updated the payment method card.', $tester->getDisplay());
        $method = self::paymentMethod(self::SEEDED_CARD);
        $config = self::configurator()->open($method);
        self::assertSame(['Credit or debit card', false, 'renamed', FakeProvider::API_KEY, 0], [$method->getName(), $method->isEnabled(), $config->string('merchantId'), $config->secret('apiKey')?->reveal(), $method->getPosition()]);
    }

    public function testKeepingDetailsChangesOnlyTheSettingsOfAnExistingMethod(): void
    {
        static::bootKernel();
        $_SERVER['TEST_FAKE_KEY'] = 'rotated-key';
        $_SERVER['TEST_FAKE_SECRET'] = 'webhook-secret';
        $options = ['--gateway' => 'fake', '--kind' => 'card', '--name' => 'Deploy name', '--position' => '7', '--keep-details' => true, '--config' => ['sandbox=false'], '--secret-env' => ['merchantId=TEST_FAKE_KEY', 'apiKey=TEST_FAKE_KEY', 'webhookSecret=TEST_FAKE_SECRET']];

        $existing = self::configure(['code' => self::SEEDED_CARD] + $options);
        $created = self::configure(['code' => 'new-card'] + $options);

        self::assertSame([Command::SUCCESS, Command::SUCCESS], [$existing->getStatusCode(), $created->getStatusCode()]);
        $method = self::paymentMethod(self::SEEDED_CARD);
        $config = self::configurator()->open($method);
        self::assertSame(['Card', 0, false, 'rotated-key', 'rotated-key', 'webhook-secret'], [$method->getName(), $method->getPosition(), $config->bool('sandbox'), $config->string('merchantId'), $config->secret('apiKey')?->reveal(), $config->secret('webhookSecret')?->reveal()]);
        $new = self::paymentMethod('new-card');
        self::assertSame(['Deploy name', 7], [$new->getName(), $new->getPosition()]);
        self::assertStringNotContainsString('rotated-key', $existing->getDisplay() . $created->getDisplay());
    }

    public function testAnInvalidMethodIsRefusedWithEachProblemAndNothingIsSaved(): void
    {
        static::bootKernel();

        $tester = self::configure(['code' => 'bad', '--gateway' => 'fake', '--kind' => 'offline', '--name' => 'Bad', '--config' => ['sandbox=maybe', 'colour=red']]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        foreach (['kind: The Fake gateway does not take offline payments.', 'gatewayConfig.sandbox: This value should be of type bool.', 'gatewayConfig.colour: colour is not a setting of the Fake gateway.', 'gatewayConfig.apiKey: This value should not be blank.'] as $problem) {
            self::assertStringContainsString($problem, (string) $display);
        }
        self::assertNull(self::entityManager()->getRepository(\Silverback\EcommerceBundle\Entity\PaymentMethod::class)->findOneBy(['code' => 'bad']));
    }

    public function testAMissingSecretVariableOrAMalformedOptionIsRefusedBeforeAnythingIsSaved(): void
    {
        static::bootKernel();

        $missing = self::configure(['code' => 'x', '--gateway' => 'fake', '--kind' => 'card', '--name' => 'X', '--secret-env' => ['apiKey=TEST_NOT_SET']]);
        $malformed = self::configure(['code' => 'x', '--gateway' => 'fake', '--kind' => 'card', '--name' => 'X', '--config' => ['merchantId']]);
        $kind = self::configure(['code' => 'x', '--gateway' => 'fake', '--kind' => 'cheque', '--name' => 'X']);

        self::assertSame([Command::INVALID, Command::INVALID, Command::INVALID], [$missing->getStatusCode(), $malformed->getStatusCode(), $kind->getStatusCode()]);
        self::assertStringContainsString('The environment variable TEST_NOT_SET is not set.', $missing->getDisplay());
        self::assertStringContainsString('Give each --config as name=value.', $malformed->getDisplay());
        self::assertStringContainsString('cheque is not a payment method kind.', $kind->getDisplay());
    }

    public function testItConfiguresApplePayWithTheDomainFileReadFromTheEnvironment(): void
    {
        static::bootKernel();
        $_SERVER['TEST_FAKE_KEY'] = 'env-key';
        $_SERVER['TEST_APPLE_PAY_FILE'] = "7B2270737049\n6422";

        $tester = self::configure(['code' => 'apple_pay', '--gateway' => 'fake', '--kind' => 'apple_pay', '--name' => 'Apple Pay', '--config' => ['sandbox=false'], '--secret-env' => ['apiKey=TEST_FAKE_KEY', 'applePayDomainAssociation=TEST_APPLE_PAY_FILE']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $method = self::paymentMethod('apple_pay');
        self::assertSame(PaymentMethodKind::ApplePay, $method->getKind());
        self::assertSame("7B2270737049\n6422", self::configurator()->open($method)->string('applePayDomainAssociation'));
        self::assertStringNotContainsString('7B2270737049', $tester->getDisplay());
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
