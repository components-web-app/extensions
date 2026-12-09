<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Secret\Secret;
use Silverback\EcommerceBundle\Payment\Secret\SecretBox;

final readonly class PaymentMethodConfigurator
{
    public function __construct(
        private GatewayRegistry $registry,
        private SecretBox $secrets,
    ) {
    }

    /**
     * @return list<array{path: string, message: string}>
     */
    public function violations(PaymentMethod $method): array
    {
        if (!$this->registry->has($method->getGatewayFactory())) {
            return '' === $method->getGatewayFactory() ? [] : [['path' => 'gatewayFactory', 'message' => UnknownGatewayException::named($method->getGatewayFactory())->getMessage()]];
        }
        $factory = $this->registry->get($method->getGatewayFactory());
        $violations = [];
        $kind = $method->getKind();
        if (null !== $kind && !\in_array($kind, $factory->getSupportedKinds(), true)) {
            $violations[] = ['path' => 'kind', 'message' => \sprintf('The %s gateway does not take %s payments.', $factory->getLabel(), $kind->value)];
        }

        $fields = self::fieldsByName($factory, $kind);
        $input = $method->getPendingConfig() ?? [];
        foreach ($input as $name => $value) {
            $field = $fields[$name] ?? null;
            if (null === $field) {
                $violations[] = ['path' => 'gatewayConfig.' . $name, 'message' => self::notASetting($factory, $name, $kind)];
            } elseif (null !== $value && !$field->accepts($value)) {
                $violations[] = ['path' => 'gatewayConfig.' . $name, 'message' => \sprintf('This value should be of type %s.', $field->type)];
            }
        }

        [$stored, $sealed] = $this->base($method);
        $values = [];
        foreach ($fields as $name => $field) {
            $value = \array_key_exists($name, $input) ? $input[$name] : ($field->secret ? ($sealed[$name] ?? null) : ($stored[$name] ?? null));
            if ($field->required && (null === $value || '' === $value)) {
                $violations[] = ['path' => 'gatewayConfig.' . $name, 'message' => 'This value should not be blank.'];
            }
            if (!$field->secret) {
                $values[$name] = $value;
            }
        }
        if (null !== $kind && [] === $violations && $factory instanceof ValidatingGatewayFactoryInterface) {
            foreach ($factory->configViolations($kind, $values) as $violation) {
                $violations[] = ['path' => 'gatewayConfig.' . $violation['field'], 'message' => $violation['message']];
            }
        }

        return $violations;
    }

    public function apply(PaymentMethod $method): void
    {
        $fields = self::fieldsByName($this->registry->get($method->getGatewayFactory()), $method->getKind());
        [$stored, $sealed] = $this->base($method);
        $stored = array_intersect_key($stored, $fields);
        $sealed = array_intersect_key($sealed, $fields);
        foreach ($method->getPendingConfig() ?? [] as $name => $value) {
            $field = $fields[$name] ?? null;
            if (null === $field) {
                continue;
            }
            if ($field->secret) {
                unset($sealed[$name]);
                if (\is_string($value) && '' !== $value) {
                    $sealed[$name] = $this->secrets->seal(new Secret($value));
                }
                continue;
            }
            unset($stored[$name]);
            if (null !== $value && $field->accepts($value)) {
                $stored[$name] = $value;
            }
        }
        $method->storeConfig($stored, $sealed);
    }

    public function open(PaymentMethod $method): GatewayConfig
    {
        $values = $method->getStoredConfig();
        foreach ($method->getSealedSecrets() as $name => $sealed) {
            $values[$name] = $this->secrets->open($sealed);
        }

        return new GatewayConfig($values);
    }

    /**
     * @return array<string, mixed>
     */
    public function adminView(PaymentMethod $method): array
    {
        $view = [];
        foreach ($this->fields($method) as $field) {
            $view[$field->name] = $field->secret ? ['set' => isset($method->getSealedSecrets()[$field->name])] : ($method->getStoredConfig()[$field->name] ?? null);
        }

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    public function publicView(PaymentMethod $method): array
    {
        $view = [];
        foreach ($this->fields($method) as $field) {
            if ($field->public && !$field->secret) {
                $view[$field->name] = $method->getStoredConfig()[$field->name] ?? null;
            }
        }
        $kind = $method->getKind();
        $factory = $this->registry->has($method->getGatewayFactory()) ? $this->registry->get($method->getGatewayFactory()) : null;

        return null !== $kind && $factory instanceof PublicConfigGatewayFactoryInterface ? $factory->publicConfig($kind, $view) : $view;
    }

    /**
     * @return list<GatewayConfigField>
     */
    private function fields(PaymentMethod $method): array
    {
        return $this->registry->has($method->getGatewayFactory()) ? array_values(self::fieldsByName($this->registry->get($method->getGatewayFactory()), $method->getKind())) : [];
    }

    /**
     * @return array{array<string, string|int|bool>, array<string, string>}
     */
    private function base(PaymentMethod $method): array
    {
        return $method->isFactoryChanged() ? [[], []] : [$method->getStoredConfig(), $method->getSealedSecrets()];
    }

    /**
     * @return array<string, GatewayConfigField>
     */
    private static function fieldsByName(GatewayFactoryInterface $factory, ?PaymentMethodKind $kind): array
    {
        $fields = [];
        foreach ($factory->getConfigFields() as $field) {
            if ($field->appliesTo($kind)) {
                $fields[$field->name] = $field;
            }
        }

        return $fields;
    }

    private static function notASetting(GatewayFactoryInterface $factory, string $name, ?PaymentMethodKind $kind): string
    {
        foreach ($factory->getConfigFields() as $field) {
            if ($field->name === $name && null !== $kind) {
                return \sprintf('%s is not a setting of the %s gateway for %s payments.', $name, $factory->getLabel(), $kind->value);
            }
        }

        return \sprintf('%s is not a setting of the %s gateway.', $name, $factory->getLabel());
    }
}
