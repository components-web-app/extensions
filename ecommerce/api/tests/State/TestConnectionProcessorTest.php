<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\State;

use ApiPlatform\Metadata\Post;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceBundle\Payment\Offline\OfflineGatewayFactory;
use Silverback\EcommerceBundle\Payment\PaymentGateways;
use Silverback\EcommerceBundle\Payment\PaymentMethods;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;
use Silverback\EcommerceBundle\State\TestConnectionProcessor;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class TestConnectionProcessorTest extends TestCase
{
    public function testAGatewayWithNothingToTestIsAConflict(): void
    {
        $registry = new GatewayRegistry([new OfflineGatewayFactory()]);
        $processor = new TestConnectionProcessor(new PaymentGateways($registry, new PaymentMethodConfigurator($registry, new SecretBox(null)), new PaymentMethods(self::createStub(EntityManagerInterface::class))));

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage(TestConnectionProcessor::NOT_TESTABLE);

        $processor->process(null, new Post(), [], ['read_data' => PaymentFixtures::method('bank', 'offline', PaymentMethodKind::Offline)]);
    }
}
