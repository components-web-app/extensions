<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Validator;

use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Tests\Payment\Gateway\StubGatewayFactory;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;
use Silverback\EcommerceBundle\Validator\ValidGatewayConfig;
use Silverback\EcommerceBundle\Validator\ValidGatewayConfigValidator;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ValidGatewayConfigValidator>
 */
class ValidGatewayConfigValidatorTest extends ConstraintValidatorTestCase
{
    public function testEachConfiguratorViolationIsRaisedAtItsPath(): void
    {
        $method = PaymentFixtures::method();
        $method->setGatewayConfig(['colour' => 'red']);

        $this->validator->validate($method, new ValidGatewayConfig());

        $this->buildViolation('colour is not a setting of the Stub gateway.')->atPath('property.path.gatewayConfig.colour')
            ->buildNextViolation('This value should not be blank.')->atPath('property.path.gatewayConfig.apiKey')
            ->assertRaised();
    }

    public function testAValidMethodOrAnotherValueRaisesNothing(): void
    {
        $method = PaymentFixtures::method();
        $method->setGatewayConfig(['apiKey' => 'k']);

        $this->validator->validate($method, new ValidGatewayConfig());
        $this->validator->validate('not a method', new ValidGatewayConfig());

        $this->assertNoViolation();
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate(PaymentFixtures::method(), new NotNull());
    }

    protected function createValidator(): ValidGatewayConfigValidator
    {
        $registry = new GatewayRegistry([new StubGatewayFactory('stub', [new GatewayConfigField('apiKey', required: true, secret: true)])]);

        return new ValidGatewayConfigValidator(new PaymentMethodConfigurator($registry, new SecretBox(null)));
    }
}
