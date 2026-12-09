<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle;

use League\Flysystem\FilesystemOperator;
use Silverback\ApiComponentsBundle\Entity\User\AbstractUser;
use Silverback\EcommerceBundle\Controller\DownloadController;
use Silverback\EcommerceBundle\Coupon\CouponAttemptLimiter;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\DependencyInjection\EmailContextPass;
use Silverback\EcommerceBundle\Entity\AbstractProduct;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\EventListener\OrderEmailListener;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Review\ReviewRateLimiter;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\RateLimiter\RateLimiterFactory;

use Symfony\Component\RateLimiter\Storage\CacheStorage;

class SilverbackEcommerceBundle extends AbstractBundle
{
    private const string COUPON_LIMITER_STORAGE = 'silverback_ecommerce.coupon_limiter.storage';
    private const string REVIEW_LIMITER_STORAGE = 'silverback_ecommerce.review_limiter.storage';

    protected string $extensionAlias = 'silverback_ecommerce';

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new EmailContextPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('currency')
                    ->defaultValue('GBP')
                    ->validate()
                        ->ifTrue(static fn (string $value): bool => 1 !== preg_match('/\A[A-Z]{3}\z/', $value))
                        ->thenInvalid('The currency must be an ISO 4217 code, such as GBP.')
                    ->end()
                ->end()
                ->scalarNode('user_class')
                    ->defaultNull()
                    ->info(\sprintf('The site\'s user entity, which extends %s. Defaults to the API Components Bundle\'s user.class_name.', AbstractUser::class))
                    ->validate()
                        ->ifTrue(static fn (mixed $class): bool => null !== $class && !self::isUserClass($class))
                        ->then(static function (mixed $class): never {
                            throw self::invalidUserClass($class);
                        })
                    ->end()
                ->end()
                ->scalarNode('product_class')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info(sprintf('The page data class of the site\'s products, which extends %s.', AbstractProduct::class))
                    ->validate()
                        ->ifTrue(static fn (string $class): bool => !is_a($class, AbstractProduct::class, true))
                        ->then(static function (string $class): never {
                            throw new InvalidConfigurationException(\sprintf('The product class "%s" must extend %s.', $class, AbstractProduct::class));
                        })
                    ->end()
                ->end()
                ->scalarNode('order_number_prefix')
                    ->defaultValue('')
                    ->info('Put before each order number, such as SHOP- for SHOP-000123.')
                    ->validate()
                        ->ifTrue(static fn (string $value): bool => 1 !== preg_match('/\A[A-Za-z0-9-]{0,24}\z/', $value))
                        ->thenInvalid('The order number prefix can have up to 24 letters, digits and hyphens.')
                    ->end()
                ->end()
                ->scalarNode('app_origin')
                    ->defaultValue('%env(ECOMMERCE_APP_ORIGIN)%')
                    ->info('The origin of the site\'s front end, such as https://example.com. The 3-D Secure page posts its result to this origin only.')
                ->end()
                ->arrayNode('order')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('unpaid_lifetime')->defaultValue(86400)->min(60)->info('Seconds before an unpaid order with no payment in progress is cancelled.')->end()
                    ->end()
                ->end()
                ->arrayNode('checkout')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('require_immediate_access_consent')->defaultTrue()->info('Paying for an order with downloads needs immediateAccessConsent: true, recorded as the order\'s immediateAccessConsentAt.')->end()
                        ->booleanNode('require_terms_acceptance')->defaultFalse()->info('Paying for any order needs termsAccepted: true, recorded as the order\'s termsAcceptedAt.')->end()
                    ->end()
                ->end()
                ->arrayNode('payment')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('reconcile_after')->defaultValue(900)->min(60)->info('Seconds before a payment still in progress is checked with the gateway.')->end()
                        ->integerNode('abandon_after')->defaultValue(3600)->min(60)->info('Seconds before a payment still in progress is abandoned.')->end()
                        ->append(self::pagePath('/checkout/complete/{id}', 'The front end\'s page the browser is sent to after a redirect payment such as PayPal, with ?payment={payment id}&status={payment status} added. {id} and {number} are replaced with the order\'s.', 'return_path'))
                    ->end()
                ->end()
                ->arrayNode('coupon_rate_limit')
                    ->info('Limits how many coupon codes can be tried on one basket, and from one IP address, in a sliding window.')
                    ->canBeDisabled()
                    ->children()
                        ->integerNode('limit')->defaultValue(10)->min(1)->end()
                        ->scalarNode('interval')
                            ->defaultValue('10 minutes')
                            ->info('A relative time such as "10 minutes" or "1 hour".')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || !self::isInterval($value))
                                ->thenInvalid('The coupon rate limit interval must be a relative time such as "10 minutes".')
                            ->end()
                        ->end()
                        ->scalarNode('cache_pool')->defaultValue('cache.app')->cannotBeEmpty()->info('The cache pool that keeps the attempts.')->end()
                    ->end()
                ->end()
                ->arrayNode('review_rate_limit')
                    ->info('Limits how many reviews one customer, and one IP address, can send in a sliding window.')
                    ->canBeDisabled()
                    ->children()
                        ->integerNode('limit')->defaultValue(5)->min(1)->end()
                        ->scalarNode('interval')
                            ->defaultValue('1 hour')
                            ->info('A relative time such as "1 hour" or "1 day".')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || !self::isInterval($value))
                                ->thenInvalid('The review rate limit interval must be a relative time such as "1 hour".')
                            ->end()
                        ->end()
                        ->scalarNode('cache_pool')->defaultValue('cache.app')->cannotBeEmpty()->info('The cache pool that keeps the reviews sent.')->end()
                    ->end()
                ->end()
                ->arrayNode('receipt')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('seller_name')->defaultNull()->info('The seller named on receipts and order emails.')->end()
                        ->arrayNode('seller_address')->scalarPrototype()->end()->info('The seller\'s address, one line per item.')->end()
                        ->scalarNode('vat_number')->defaultNull()->end()
                        ->floatNode('vat_rate')->defaultValue(0.0)->min(0)->info('The VAT percentage included in the shop\'s prices, shown on receipts.')->end()
                        ->scalarNode('vat_wording')->defaultNull()->info('The VAT line on receipts and order emails, such as "VAT: zero-rated".')->end()
                        ->append(self::pagePath('/account/orders/{id}/receipt', 'The front end\'s receipt page, linked from the order emails. {id} and {number} are replaced with the order\'s.'))
                    ->end()
                ->end()
                ->arrayNode('downloads')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('storage')->defaultNull()->info(\sprintf('The id of the %s service that holds the paid files, such as a league/flysystem-bundle storage.', FilesystemOperator::class))->end()
                        ->integerNode('link_lifetime')->defaultValue(300)->min(10)->max(3600)->info('Seconds a signed download link works for.')->end()
                        ->append(self::pagePath('/account/orders/{id}', 'The front end\'s page with an order\'s downloads, linked from the order confirmation. {id} is the order\'s id.'))
                    ->end()
                ->end()
                ->arrayNode('emails')
                    ->canBeDisabled()
                    ->children()
                        ->arrayNode('admin_recipients')->scalarPrototype()->cannotBeEmpty()->end()->info('Who is emailed about each paid order and each payment alert.')->end()
                    ->end()
                ->end()
                ->scalarNode('secrets_key')->defaultValue('%env(default::ECOMMERCE_SECRETS_KEY)%')->info('A base64 32-byte key that encrypts payment method secrets, such as a gateway API key. Generate one with: php -r "echo base64_encode(random_bytes(32));"')->end()
                ->arrayNode('review_requests')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('delay_days')->defaultValue(30)->min(1)->info('Days after payment before ecommerce:orders:request-reviews asks the customer for a review.')->end()
                        ->integerNode('window_days')->defaultValue(30)->min(1)->info('Days after it was due that an order is still asked; older ones are skipped, so a long pause never sends a backlog.')->end()
                    ->end()
                ->end()
                ->arrayNode('reports')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('timezone')
                            ->defaultValue('UTC')
                            ->info('The timezone a report\'s days and months are read in, such as Europe/London.')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || !\in_array($value, \DateTimeZone::listIdentifiers(), true))
                                ->thenInvalid('The report timezone must be a timezone identifier, such as Europe/London.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $userClass = self::userClass($builder);
        $builder->prependExtensionConfig($this->extensionAlias, ['user_class' => $userClass]);
        $targets = [AbstractUser::class => $userClass];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $targets[AbstractProduct::class] = $config['product_class'] ?? $targets[AbstractProduct::class] ?? null;
        }

        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'resolve_target_entities' => array_filter($targets),
                'mappings' => [
                    'SilverbackEcommerceBundle' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Silverback\\EcommerceBundle\\Entity',
                        'alias' => 'SilverbackEcommerce',
                    ],
                ],
            ],
        ]);
        $builder->prependExtensionConfig('framework', ['workflows' => self::workflows()]);
        $builder->prependExtensionConfig('api_platform', [
            'mapping' => ['paths' => [__DIR__ . '/Entity', __DIR__ . '/ApiResource']],
        ]);

        if ($builder->hasExtension('silverback_api_components')) {
            $builder->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'SilverbackEcommerceCwa' => [
                            'is_bundle' => false,
                            'type' => 'attribute',
                            'dir' => __DIR__ . '/Cwa',
                            'prefix' => 'Silverback\\EcommerceBundle\\Cwa',
                            'alias' => 'SilverbackEcommerceCwa',
                        ],
                    ],
                ],
            ]);
            $builder->prependExtensionConfig('api_platform', [
                'mapping' => ['paths' => [__DIR__ . '/Cwa']],
            ]);
        }
    }

    /**
     * @param array{currency: string, user_class: class-string<AbstractUser>, product_class: class-string<AbstractProduct>, order_number_prefix: string, app_origin: string, order: array{unpaid_lifetime: int}, checkout: array{require_immediate_access_consent: bool, require_terms_acceptance: bool}, payment: array{reconcile_after: int, abandon_after: int, return_path: string}, coupon_rate_limit: array{enabled: bool, limit: int, interval: string, cache_pool: string}, review_rate_limit: array{enabled: bool, limit: int, interval: string, cache_pool: string}, receipt: array{seller_name: ?string, seller_address: list<string>, vat_number: ?string, vat_rate: float, vat_wording: ?string, page_path: string}, downloads: array{storage: ?string, link_lifetime: int, page_path: string}, emails: array{enabled: bool, admin_recipients: list<string>}, secrets_key: ?string, reports: array{timezone: string}} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('silverback_ecommerce.currency', $config['currency'])
            ->set('silverback_ecommerce.user_class', $config['user_class'])
            ->set('silverback_ecommerce.product_class', $config['product_class'])
            ->set('silverback_ecommerce.order_number_prefix', $config['order_number_prefix'])
            ->set('silverback_ecommerce.order.unpaid_lifetime', $config['order']['unpaid_lifetime'])
            ->set('silverback_ecommerce.checkout.require_immediate_access_consent', $config['checkout']['require_immediate_access_consent'])
            ->set('silverback_ecommerce.checkout.require_terms_acceptance', $config['checkout']['require_terms_acceptance'])
            ->set('silverback_ecommerce.payment.reconcile_after', $config['payment']['reconcile_after'])
            ->set('silverback_ecommerce.payment.abandon_after', $config['payment']['abandon_after'])
            ->set('silverback_ecommerce.payment.return_path', $config['payment']['return_path'])
            ->set('silverback_ecommerce.receipt.seller_name', $config['receipt']['seller_name'])
            ->set('silverback_ecommerce.receipt.seller_address', $config['receipt']['seller_address'])
            ->set('silverback_ecommerce.receipt.vat_number', $config['receipt']['vat_number'])
            ->set('silverback_ecommerce.receipt.vat_rate', (float) $config['receipt']['vat_rate'])
            ->set('silverback_ecommerce.receipt.vat_wording', $config['receipt']['vat_wording'])
            ->set('silverback_ecommerce.receipt.page_path', $config['receipt']['page_path'])
            ->set('silverback_ecommerce.downloads.link_lifetime', $config['downloads']['link_lifetime'])
            ->set('silverback_ecommerce.downloads.page_path', $config['downloads']['page_path'])
            ->set('silverback_ecommerce.emails.enabled', $config['emails']['enabled'])
            ->set('silverback_ecommerce.emails.admin_recipients', $config['emails']['admin_recipients'])
            ->set('silverback_ecommerce.secrets_key', $config['secrets_key'])
            ->set('silverback_ecommerce.review_requests.delay_days', $config['review_requests']['delay_days'])
            ->set('silverback_ecommerce.review_requests.window_days', $config['review_requests']['window_days'])
            ->set('silverback_ecommerce.reports.timezone', $config['reports']['timezone']);
        $container->import('../config/services.php');

        $services = $container->services();
        $services->get(DownloadController::class)->arg('$storage', null === $config['downloads']['storage'] ? null : service($config['downloads']['storage']));
        if (!$config['emails']['enabled']) {
            $services->remove(OrderEmailListener::class);
        }
        $services->get(AppOrigin::class)->arg('$origin', $config['app_origin']);
        $services->get(CurrentCustomer::class)->arg('$userClass', param('silverback_ecommerce.user_class'));

        $this->loadCouponRateLimit($config['coupon_rate_limit'], $services);
        $this->loadReviewRateLimit($config['review_rate_limit'], $services);
    }

    /**
     * @return class-string<AbstractUser>
     */
    private static function userClass(ContainerBuilder $builder): string
    {
        $class = null;
        foreach ($builder->getExtensionConfig('silverback_api_components') as $config) {
            $class = $config['user']['class_name'] ?? $class;
        }
        foreach ($builder->getExtensionConfig('silverback_ecommerce') as $config) {
            $class = $config['user_class'] ?? $class;
        }
        if (null === $class) {
            throw new InvalidConfigurationException('Set silverback_ecommerce.user_class, or the API Components Bundle\'s user.class_name.');
        }
        if (!self::isUserClass($class)) {
            throw self::invalidUserClass($class);
        }

        return $class;
    }

    private static function isUserClass(mixed $class): bool
    {
        return \is_string($class) && is_a($class, AbstractUser::class, true);
    }

    private static function invalidUserClass(mixed $class): InvalidConfigurationException
    {
        return new InvalidConfigurationException(\sprintf('The user class "%s" must extend %s.', \is_scalar($class) ? $class : get_debug_type($class), AbstractUser::class));
    }

    /**
     * @param array{enabled: bool, limit: int, interval: string, cache_pool: string} $config
     */
    private function loadReviewRateLimit(array $config, ServicesConfigurator $services): void
    {
        $limiter = $services->get(ReviewRateLimiter::class);
        if (!$config['enabled']) {
            $limiter->arg('$perCustomer', null)->arg('$perClient', null);

            return;
        }
        $services->set(self::REVIEW_LIMITER_STORAGE, CacheStorage::class)->args([service($config['cache_pool'])]);
        $limiters = [];
        foreach (['customer', 'client'] as $scope) {
            $limiters[$scope] = service($id = 'silverback_ecommerce.review_limiter.' . $scope);
            $services->set($id, RateLimiterFactory::class)->args([
                ['id' => 'ecommerce_review_' . $scope, 'policy' => 'sliding_window', 'limit' => $config['limit'], 'interval' => $config['interval']],
                service(self::REVIEW_LIMITER_STORAGE),
            ]);
        }
        $limiter->arg('$perCustomer', $limiters['customer'])->arg('$perClient', $limiters['client']);
    }

    /**
     * @param array{enabled: bool, limit: int, interval: string, cache_pool: string} $config
     */
    private function loadCouponRateLimit(array $config, ServicesConfigurator $services): void
    {
        $limiter = $services->get(CouponAttemptLimiter::class);
        if (!$config['enabled']) {
            $limiter->arg('$perBasket', null)->arg('$perClient', null);

            return;
        }
        $services->set(self::COUPON_LIMITER_STORAGE, CacheStorage::class)->args([service($config['cache_pool'])]);
        $limiters = [];
        foreach (['basket', 'client'] as $scope) {
            $limiters[$scope] = service($id = 'silverback_ecommerce.coupon_limiter.' . $scope);
            $services->set($id, RateLimiterFactory::class)->args([
                ['id' => 'ecommerce_coupon_' . $scope, 'policy' => 'sliding_window', 'limit' => $config['limit'], 'interval' => $config['interval']],
                service(self::COUPON_LIMITER_STORAGE),
            ]);
        }
        $limiter->arg('$perBasket', $limiters['basket'])->arg('$perClient', $limiters['client']);
    }

    private static function pagePath(string $default, string $info, string $name = 'page_path'): ScalarNodeDefinition
    {
        return (new ScalarNodeDefinition($name))
            ->defaultValue($default)
            ->info($info)
            ->validate()
                ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || 1 !== preg_match('#\A/(?!/)[^\s\\\\]*\z#', $value))
                ->thenInvalid('A page path is a path on the app origin, such as /account/orders/{id}.')
            ->end();
    }

    private static function isInterval(string $value): bool
    {
        try {
            $interval = \DateInterval::createFromDateString($value);
        } catch (\Throwable) {
            return false;
        }

        return $interval instanceof \DateInterval && (new \DateTimeImmutable('@0'))->add($interval)->getTimestamp() > 0;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function workflows(): array
    {
        $states = static fn (array $cases): array => array_map(static fn (\BackedEnum $case): string => (string) $case->value, $cases);

        return [
            OrderState::WORKFLOW => [
                'type' => 'state_machine',
                'marking_store' => ['type' => 'method', 'property' => 'state'],
                'supports' => [Order::class],
                'initial_marking' => OrderState::AwaitingPayment->value,
                'places' => $states(OrderState::cases()),
                'transitions' => [
                    ['name' => OrderState::PAY, 'from' => OrderState::AwaitingPayment->value, 'to' => OrderState::Paid->value],
                    ['name' => OrderState::CANCEL, 'from' => OrderState::AwaitingPayment->value, 'to' => OrderState::Cancelled->value],
                    ['name' => OrderState::REFUND, 'from' => OrderState::Paid->value, 'to' => OrderState::Refunded->value],
                ],
            ],
            PaymentStatus::WORKFLOW => [
                'type' => 'state_machine',
                'marking_store' => ['type' => 'method', 'property' => 'status'],
                'supports' => [Payment::class],
                'initial_marking' => PaymentStatus::New->value,
                'places' => $states(PaymentStatus::cases()),
                'transitions' => [
                    ['name' => PaymentStatus::SUBMIT, 'from' => PaymentStatus::New->value, 'to' => PaymentStatus::Pending->value],
                    ['name' => PaymentStatus::CHALLENGE, 'from' => PaymentStatus::Pending->value, 'to' => PaymentStatus::Challenge->value],
                    ['name' => PaymentStatus::SUCCEED, 'from' => [PaymentStatus::Pending->value, PaymentStatus::Challenge->value], 'to' => PaymentStatus::Succeeded->value],
                    ['name' => PaymentStatus::FAIL, 'from' => [PaymentStatus::Pending->value, PaymentStatus::Challenge->value], 'to' => PaymentStatus::Failed->value],
                    ['name' => PaymentStatus::REFUND, 'from' => PaymentStatus::Succeeded->value, 'to' => PaymentStatus::Refunded->value],
                    ['name' => PaymentStatus::ABANDON, 'from' => $states(PaymentStatus::inFlight()), 'to' => PaymentStatus::Abandoned->value],
                ],
            ],
        ];
    }
}
