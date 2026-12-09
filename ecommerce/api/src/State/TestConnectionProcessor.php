<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestResult;
use Silverback\EcommerceBundle\Payment\PaymentGateways;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @implements ProcessorInterface<PaymentMethod, ConnectionTestResult>
 */
final readonly class TestConnectionProcessor implements ProcessorInterface
{
    public const string NOT_TESTABLE = 'This payment method\'s gateway has no connection to test.';

    public function __construct(private PaymentGateways $gateways)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ConnectionTestResult
    {
        $method = $context['read_data'] ?? $data;
        \assert($method instanceof PaymentMethod);
        $gateway = $this->gateways->forMethod($method);
        if (!$gateway instanceof ConnectionTestingGatewayInterface) {
            throw new ConflictHttpException(self::NOT_TESTABLE);
        }

        return $gateway->testConnection();
    }
}
