<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Payment\PaymentGateways;
use Silverback\EcommerceBundle\Payment\PaymentMethods;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\Tests\Payment\Gateway\StubGatewayFactory;
use Silverback\EcommerceBundle\Tests\Payment\Secret\SecretBoxTest;

class PaymentGatewaysTest extends TestCase
{
    /**
     * @var list<array{array<string, mixed>, array<string, string>|null}>
     */
    private array $lookups = [];

    public function testAMethodBuildsItsGatewayFromItsOpenedSettings(): void
    {
        $factory = new StubGatewayFactory('stub', [new GatewayConfigField('apiKey', required: true, secret: true)]);
        [$gateways, $configurator] = $this->gateways($factory);
        $method = PaymentFixtures::method();
        $method->setGatewayConfig(['apiKey' => 'k-1']);
        $configurator->apply($method);

        $gateways->forMethod($method);

        self::assertSame('k-1', $factory->built?->secret('apiKey')?->reveal());
    }

    public function testAPaymentUsesItsOwnMethod(): void
    {
        [$gateways] = $this->gateways(new StubGatewayFactory());

        self::assertNotNull($gateways->forPayment(PaymentFixtures::payment()));
        self::assertSame([], $this->lookups);
    }

    public function testAPaymentWithoutAMethodUsesTheFirstMethodOnItsGateway(): void
    {
        $fallback = PaymentFixtures::method('first');
        [$gateways] = $this->gateways(new StubGatewayFactory(), $fallback);
        $payment = new Payment(PaymentFixtures::order(), 'stub', new \DateTimeImmutable());

        self::assertNotNull($gateways->forPayment($payment));
        self::assertSame([[['gatewayFactory' => 'stub'], ['position' => 'ASC', 'code' => 'ASC']]], $this->lookups);
    }

    public function testAPaymentWhoseGatewayHasNoMethodOrIsNotInstalledHasNoGateway(): void
    {
        [$none] = $this->gateways(new StubGatewayFactory());
        [$moved] = $this->gateways(new StubGatewayFactory());
        $payment = PaymentFixtures::payment();
        $payment->getPaymentMethod()?->setGatewayFactory('other');

        self::assertNull($none->forPayment(new Payment(PaymentFixtures::order(), 'stub', new \DateTimeImmutable())));
        self::assertNull($moved->forPayment($payment));
        self::assertNull($moved->forPayment(new Payment(PaymentFixtures::order(), 'sylius', new \DateTimeImmutable())));
        self::assertSame([true, false], [$none->isInstalled('stub'), $none->isInstalled('sylius')]);
    }

    public function testTheLookupsAskForEnabledMethodsInPositionOrder(): void
    {
        $method = PaymentFixtures::method();
        [, , $methods] = $this->gateways(new StubGatewayFactory(), $method);

        self::assertSame([$method, $method], [$methods->enabled('card'), $methods->firstEnabled(PaymentMethodKind::PayPal)]);
        self::assertSame([
            [['code' => 'card', 'enabled' => true], null],
            [['kind' => PaymentMethodKind::PayPal, 'enabled' => true], ['position' => 'ASC', 'code' => 'ASC']],
        ], $this->lookups);
    }

    /**
     * @return array{PaymentGateways, PaymentMethodConfigurator, PaymentMethods}
     */
    private function gateways(StubGatewayFactory $factory, ?PaymentMethod $found = null): array
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(function (array $criteria, ?array $orderBy = null) use ($found): ?PaymentMethod {
            $this->lookups[] = [$criteria, $orderBy];

            return $found;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $registry = new GatewayRegistry([$factory]);
        $configurator = new PaymentMethodConfigurator($registry, new SecretBox(SecretBoxTest::key()));
        $methods = new PaymentMethods($entityManager);

        return [new PaymentGateways($registry, $configurator, $methods), $configurator, $methods];
    }
}
