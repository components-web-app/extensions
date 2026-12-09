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
use ApiPlatform\State\ProviderInterface;
use Silverback\EcommerceBundle\ApiResource\PaymentGateway;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;

/**
 * @implements ProviderInterface<PaymentGateway>
 */
final readonly class PaymentGatewayProvider implements ProviderInterface
{
    public function __construct(private GatewayRegistry $registry)
    {
    }

    /**
     * @return list<PaymentGateway>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $gateways = [];
        foreach ($this->registry->all() as $factory) {
            $gateways[] = new PaymentGateway(
                $factory->getName(),
                $factory->getLabel(),
                array_map(static fn (PaymentMethodKind $kind): string => $kind->value, array_values($factory->getSupportedKinds())),
                array_map(static fn (GatewayConfigField $field): array => [
                    'name' => $field->name,
                    'label' => $field->label,
                    'type' => $field->type,
                    'required' => $field->required,
                    'secret' => $field->secret,
                    'public' => $field->public,
                    'kinds' => array_map(static fn (PaymentMethodKind $kind): string => $kind->value, $field->kinds),
                ], array_values($factory->getConfigFields())),
            );
        }
        usort($gateways, static fn (PaymentGateway $a, PaymentGateway $b): int => $a->name <=> $b->name);

        return $gateways;
    }
}
