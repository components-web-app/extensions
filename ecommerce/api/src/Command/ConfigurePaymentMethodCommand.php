<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'ecommerce:payment-method:configure', description: 'Creates or updates a payment method, reading its secrets from environment variables, so a deploy can set up the methods a site takes.')]
final readonly class ConfigurePaymentMethodCommand
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GatewayRegistry $registry,
        private PaymentMethodConfigurator $configurator,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @param list<string> $config
     * @param list<string> $secretEnv
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The method\'s code, such as card.')]
        string $code,
        #[Option('The gateway that takes the payments, such as offline. Needed to create a method.')]
        ?string $gateway = null,
        #[Option('The kind of payment: card, paypal, apple_pay, google_pay or offline. Needed to create a method.')]
        ?string $kind = null,
        #[Option('The name customers see. Needed to create a method.')]
        ?string $name = null,
        #[Option('Where the method is listed, lowest first.')]
        ?int $position = null,
        #[Option('Stop customers choosing the method.')]
        bool $disable = false,
        #[Option('On a method that already exists, change only its gateway settings, so a deploy never undoes an admin\'s changes.')]
        bool $keepDetails = false,
        #[Option('A setting that is not secret, as name=value.')]
        array $config = [],
        #[Option('A setting read from an environment variable, as name=ENVIRONMENT_VARIABLE, so its value never appears in a command line.')]
        array $secretEnv = [],
    ): int {
        $method = $this->entityManager->getRepository(PaymentMethod::class)->findOneBy(['code' => $code]);
        $created = !$method instanceof PaymentMethod;
        if (!$method instanceof PaymentMethod) {
            $method = new PaymentMethod();
            $method->setCode($code);
        }

        if ($keepDetails && !$created) {
            $gateway = $kind = $name = $position = null;
            $disable = false;
        }

        $kindValue = null === $kind ? null : PaymentMethodKind::tryFrom($kind);
        if (null !== $kind && null === $kindValue) {
            $io->error(\sprintf('%s is not a payment method kind.', $kind));

            return Command::INVALID;
        }
        if (null !== $gateway) {
            $method->setGatewayFactory($gateway);
        }
        if (null !== $kindValue) {
            $method->setKind($kindValue);
        }
        if (null !== $name) {
            $method->setName($name);
        }
        if (null !== $position) {
            $method->setPosition($position);
        }
        if ($disable) {
            $method->setEnabled(false);
        }

        $fields = $this->registry->has($method->getGatewayFactory()) ? $this->registry->get($method->getGatewayFactory())->getConfigFields() : [];
        $types = [];
        foreach ($fields as $field) {
            $types[$field->name] = $field->type;
        }
        $values = [];
        foreach ($config as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            if (null === $value || '' === $key) {
                $io->error('Give each --config as name=value.');

                return Command::INVALID;
            }
            $values[$key] = self::typed($value, $types[$key] ?? GatewayConfigField::STRING);
        }
        foreach ($secretEnv as $pair) {
            [$key, $variable] = array_pad(explode('=', $pair, 2), 2, null);
            if (null === $variable || '' === $key || '' === $variable) {
                $io->error('Give each --secret-env as name=ENVIRONMENT_VARIABLE.');

                return Command::INVALID;
            }
            $secret = self::environment($variable);
            if (null === $secret) {
                $io->error(\sprintf('The environment variable %s is not set.', $variable));

                return Command::INVALID;
            }
            $values[$key] = $secret;
        }
        if ([] !== $values) {
            $method->setGatewayConfig($values);
        }

        $violations = $this->validator->validate($method);
        if (\count($violations) > 0) {
            $problems = [];
            foreach ($violations as $violation) {
                $problems[] = \sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage());
            }
            $io->error(['The payment method was not saved:', ...$problems]);
            if (!$created) {
                $this->entityManager->refresh($method);
            }

            return Command::INVALID;
        }

        $this->configurator->apply($method);
        $this->entityManager->persist($method);
        $this->entityManager->flush();
        $io->success(\sprintf($created ? 'Created the payment method %s.' : 'Updated the payment method %s.', $code));

        return Command::SUCCESS;
    }

    private static function typed(string $value, string $type): string|int|bool
    {
        return match (true) {
            GatewayConfigField::BOOL === $type && \in_array(strtolower($value), ['true', '1', 'yes'], true) => true,
            GatewayConfigField::BOOL === $type && \in_array(strtolower($value), ['false', '0', 'no'], true) => false,
            GatewayConfigField::INT === $type && 1 === preg_match('/\A-?\d+\z/', $value) => (int) $value,
            default => $value,
        };
    }

    private static function environment(string $variable): ?string
    {
        $value = $_SERVER[$variable] ?? $_ENV[$variable] ?? getenv($variable);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
