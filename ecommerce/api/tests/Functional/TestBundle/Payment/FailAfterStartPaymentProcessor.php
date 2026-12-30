<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;

/**
 * @implements ProcessorInterface<mixed, mixed>
 */
final class FailAfterStartPaymentProcessor implements ProcessorInterface
{
    public static bool $fail = false;

    /**
     * @param ProcessorInterface<mixed, mixed> $inner
     */
    public function __construct(private readonly ProcessorInterface $inner)
    {
    }

    public static function reset(): void
    {
        self::$fail = false;
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $result = $this->inner->process($data, $operation, $uriVariables, $context);
        if (self::$fail) {
            throw new \RuntimeException('The request failed after the payment was written.');
        }

        return $result;
    }
}
