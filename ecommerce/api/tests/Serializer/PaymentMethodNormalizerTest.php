<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Serializer;

use ApiPlatform\State\SerializerContextBuilderInterface;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Serializer\AdminPaymentMethodContextBuilder;
use Silverback\EcommerceBundle\Serializer\PaymentMethodNormalizer;
use Silverback\EcommerceBundle\Tests\Payment\Gateway\StubGatewayFactory;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;
use Silverback\EcommerceBundle\Tests\Payment\Secret\SecretBoxTest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class PaymentMethodNormalizerTest extends TestCase
{
    public function testEveryoneReadsThePublicSettingsAndAdminsTheRestWithSecretsOnlyAsSet(): void
    {
        $public = self::normalize([PaymentMethod::READ]);
        $admin = self::normalize([PaymentMethod::READ, AdminPaymentMethodContextBuilder::GROUP]);

        self::assertSame('{"code":"card","publicConfig":{"publicKey":"pk"}}', json_encode($public, \JSON_THROW_ON_ERROR));
        self::assertSame('{"code":"card","publicConfig":{"publicKey":"pk"},"gatewayConfig":{"apiKey":{"set":true},"publicKey":"pk","merchant":"m-1"}}', json_encode($admin, \JSON_THROW_ON_ERROR));
    }

    public function testAnotherNormalizationOfAMethodIsLeftAlone(): void
    {
        self::assertSame(['code' => 'card'], self::normalize(['payment_method:write']));
    }

    public function testItNormalizesEachMethodOnce(): void
    {
        $normalizer = new PaymentMethodNormalizer(self::configurator());

        self::assertSame(
            [true, false, false, [PaymentMethod::class => false]],
            [$normalizer->supportsNormalization(new PaymentMethod()), $normalizer->supportsNormalization(new PaymentMethod(), null, ['silverback_ecommerce_payment_method_normalizer_called' => true]), $normalizer->supportsNormalization(new \stdClass()), $normalizer->getSupportedTypes(null)],
        );
    }

    public function testAdminsGetTheAdminGroupOnPaymentMethodReadsOnly(): void
    {
        self::assertSame(
            [
                [PaymentMethod::READ, AdminPaymentMethodContextBuilder::GROUP],
                [PaymentMethod::READ],
                [PaymentMethod::READ],
                ['order:read'],
                ['payment_method:write'],
            ],
            [
                self::contextGroups(true, PaymentMethod::class, [PaymentMethod::READ], true),
                self::contextGroups(false, PaymentMethod::class, [PaymentMethod::READ], true),
                self::contextGroups(true, PaymentMethod::class, [PaymentMethod::READ], false),
                self::contextGroups(true, Order::class, ['order:read'], true),
                self::contextGroups(true, PaymentMethod::class, ['payment_method:write'], true),
            ],
        );
    }

    /**
     * @param list<string> $groups
     *
     * @return list<string>
     */
    private static function contextGroups(bool $admin, string $class, array $groups, bool $normalization): array
    {
        $decorated = self::createStub(SerializerContextBuilderInterface::class);
        $decorated->method('createFromRequest')->willReturn(['resource_class' => $class, 'groups' => $groups]);
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($admin);

        return (new AdminPaymentMethodContextBuilder($decorated, $checker))->createFromRequest(new Request(), $normalization)['groups'];
    }

    /**
     * @param list<string> $groups
     */
    private static function normalize(array $groups): mixed
    {
        $inner = new class implements NormalizerInterface {
            public function normalize(mixed $data, ?string $format = null, array $context = []): array
            {
                return ['code' => 'card'];
            }

            public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
            {
                return true;
            }

            public function getSupportedTypes(?string $format): array
            {
                return ['*' => false];
            }
        };
        $configurator = self::configurator();
        $method = PaymentFixtures::method();
        $method->setGatewayConfig(['apiKey' => 'secret-key', 'publicKey' => 'pk', 'merchant' => 'm-1']);
        $configurator->apply($method);
        $normalizer = new PaymentMethodNormalizer($configurator);
        $normalizer->setNormalizer($inner);

        return $normalizer->normalize($method, 'jsonld', ['groups' => $groups]);
    }

    private static function configurator(): PaymentMethodConfigurator
    {
        return new PaymentMethodConfigurator(new GatewayRegistry([new StubGatewayFactory('stub', [
            new GatewayConfigField('apiKey', required: true, secret: true),
            new GatewayConfigField('publicKey', public: true),
            new GatewayConfigField('merchant'),
        ])]), new SecretBox(SecretBoxTest::key()));
    }
}
