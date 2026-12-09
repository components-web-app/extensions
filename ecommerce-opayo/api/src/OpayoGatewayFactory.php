<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle;

use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\ApplePayDomainAssociation;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfigField;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\PublicConfigGatewayFactoryInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ValidatingGatewayFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OpayoGatewayFactory implements PublicConfigGatewayFactoryInterface, ValidatingGatewayFactoryInterface
{
    public const string NAME = 'opayo';
    public const string SANDBOX_HOST = 'https://sandbox.opayo.eu.elavon.com/api/v1';
    public const string LIVE_HOST = 'https://live.opayo.eu.elavon.com/api/v1';
    public const string GOOGLE_PAY_GATEWAY_MERCHANT_ID = 'googlePayGatewayMerchantId';
    public const string GOOGLE_PAY_MERCHANT_ID = 'googlePayMerchantId';
    public const string GOOGLE_PAY_ENVIRONMENT = 'googlePayEnvironment';
    public const string GOOGLE_PAY_TEST = 'TEST';
    public const string GOOGLE_PAY_PRODUCTION = 'PRODUCTION';

    public function __construct(
        #[Autowire(service: 'silverback_ecommerce_opayo.http_client')]
        private HttpClientInterface $client,
        private AppOrigin $appOrigin,
        private LoggerInterface $logger,
        private string $sandboxHost = self::SANDBOX_HOST,
        private string $liveHost = self::LIVE_HOST,
    ) {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getLabel(): string
    {
        return 'Opayo Pi';
    }

    public function getConfigFields(): array
    {
        return [
            new GatewayConfigField('vendorName', required: true, label: 'Vendor name'),
            new GatewayConfigField('integrationKey', required: true, secret: true, label: 'Integration key'),
            new GatewayConfigField('integrationPassword', required: true, secret: true, label: 'Integration password'),
            new GatewayConfigField('sandbox', GatewayConfigField::BOOL, public: true, label: 'Sandbox'),
            new GatewayConfigField(ApplePayDomainAssociation::SETTING, GatewayConfigField::TEXT, label: 'Apple Pay domain verification file', kinds: [PaymentMethodKind::ApplePay]),
            new GatewayConfigField(self::GOOGLE_PAY_GATEWAY_MERCHANT_ID, required: true, public: true, label: 'Google Pay gateway merchant ID', kinds: [PaymentMethodKind::GooglePay]),
            new GatewayConfigField(self::GOOGLE_PAY_MERCHANT_ID, public: true, label: 'Google merchant ID', kinds: [PaymentMethodKind::GooglePay]),
            new GatewayConfigField(self::GOOGLE_PAY_ENVIRONMENT, public: true, label: 'Google Pay environment', kinds: [PaymentMethodKind::GooglePay]),
        ];
    }

    public function getSupportedKinds(): array
    {
        return [PaymentMethodKind::Card, PaymentMethodKind::PayPal, PaymentMethodKind::ApplePay, PaymentMethodKind::GooglePay];
    }

    public function publicConfig(PaymentMethodKind $kind, array $values): array
    {
        if (PaymentMethodKind::GooglePay !== $kind) {
            return $values;
        }

        return [
            'gatewayMerchantId' => $values[self::GOOGLE_PAY_GATEWAY_MERCHANT_ID] ?? null,
            'environment' => self::googlePayEnvironment($values),
            'merchantId' => $values[self::GOOGLE_PAY_MERCHANT_ID] ?? null,
        ];
    }

    public function configViolations(PaymentMethodKind $kind, array $values): array
    {
        if (PaymentMethodKind::GooglePay !== $kind) {
            return [];
        }
        $environment = $values[self::GOOGLE_PAY_ENVIRONMENT] ?? null;
        if (null !== $environment && !\in_array($environment, [self::GOOGLE_PAY_TEST, self::GOOGLE_PAY_PRODUCTION], true)) {
            return [['field' => self::GOOGLE_PAY_ENVIRONMENT, 'message' => 'Choose TEST or PRODUCTION.']];
        }
        $merchantId = $values[self::GOOGLE_PAY_MERCHANT_ID] ?? null;
        if (self::GOOGLE_PAY_PRODUCTION === self::googlePayEnvironment($values) && (!\is_string($merchantId) || '' === $merchantId)) {
            return [['field' => self::GOOGLE_PAY_MERCHANT_ID, 'message' => 'This value should not be blank.']];
        }

        return [];
    }

    public function create(GatewayConfig $config): PaymentGatewayInterface
    {
        return new OpayoPiGateway(
            $this->client,
            $this->appOrigin,
            $this->logger,
            $config->bool('sandbox') ? $this->sandboxHost : $this->liveHost,
            $config->secret('integrationKey') ?? throw new \LogicException('This Opayo payment method has no integration key.'),
            $config->secret('integrationPassword') ?? throw new \LogicException('This Opayo payment method has no integration password.'),
            $config->string('vendorName') ?? throw new \LogicException('This Opayo payment method has no vendor name.'),
        );
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function googlePayEnvironment(array $values): string
    {
        $environment = $values[self::GOOGLE_PAY_ENVIRONMENT] ?? null;
        if (\is_string($environment) && '' !== $environment) {
            return $environment;
        }

        return true === ($values['sandbox'] ?? null) ? self::GOOGLE_PAY_TEST : self::GOOGLE_PAY_PRODUCTION;
    }
}
