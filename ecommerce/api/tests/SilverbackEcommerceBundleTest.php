<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\EventListener\OrderEmailListener;
use Silverback\EcommerceBundle\SilverbackEcommerceBundle;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\Product;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

class SilverbackEcommerceBundleTest extends TestCase
{
    public function test_the_cwa_page_components_are_mapped_only_beside_the_api_components_bundle(): void
    {
        $cwaDir = \dirname(__DIR__).'/src/Cwa';

        self::assertSame([[], []], self::prependedCwaMappings(false, $cwaDir));
        self::assertSame([
            [['is_bundle' => false, 'type' => 'attribute', 'dir' => $cwaDir, 'prefix' => 'Silverback\\EcommerceBundle\\Cwa', 'alias' => 'SilverbackEcommerceCwa']],
            [$cwaDir],
        ], self::prependedCwaMappings(true, $cwaDir));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCustomerClasses(): iterable
    {
        yield 'a class that is not a customer' => [\stdClass::class];
        yield 'a class that does not exist' => ['App\Entity\MissingUser'];
    }

    #[DataProvider('invalidCustomerClasses')]
    public function testTheCustomerClassMustImplementTheCustomerInterface(string $customerClass): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('The customer class "%s" must implement Silverback\EcommerceBundle\Model\CustomerInterface.', $customerClass));

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => $customerClass, 'product_class' => Product::class]]);
    }

    public function testACustomerClassThatImplementsTheCustomerInterfaceIsAccepted(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class]]);

        self::assertSame(['GBP', User::class], [$config['currency'], $config['customer_class']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidProductClasses(): iterable
    {
        yield 'a class that is not product page data' => [\stdClass::class];
        yield 'a class that does not exist' => ['App\Entity\MissingBook'];
    }

    #[DataProvider('invalidProductClasses')]
    public function test_the_product_class_must_extend_the_abstract_product(string $productClass): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('The product class "%s" must extend Silverback\EcommerceBundle\Entity\AbstractProduct.', $productClass));

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => $productClass]]);
    }

    public function test_the_product_class_is_required(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class]]);
    }

    public function test_a_product_class_that_extends_the_abstract_product_is_accepted(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class]]);

        self::assertSame(Product::class, $config['product_class']);
    }

    public function testTheSecretsKeyAndTheAppOriginDefaultToEnvironmentVariables(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class]]);

        self::assertSame('%env(default::ECOMMERCE_SECRETS_KEY)%', $config['secrets_key']);
        self::assertArrayNotHasKey('opayo', $config);
        self::assertSame('%env(ECOMMERCE_APP_ORIGIN)%', $config['app_origin']);
        self::assertSame(['', ['unpaid_lifetime' => 86400], ['reconcile_after' => 900, 'abandon_after' => 3600, 'return_path' => '/checkout/complete/{id}']], [$config['order_number_prefix'], $config['order'], $config['payment']]);
    }

    public function testAnOrderNumberPrefixIsLimitedToLettersDigitsAndHyphens(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class, 'order_number_prefix' => 'SHOP/<script>']]);
    }

    public function testApplyingCouponCodesIsLimitedToTenTriesInTenMinutesByDefault(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class]]);

        self::assertSame(['enabled' => true, 'limit' => 10, 'interval' => '10 minutes', 'cache_pool' => 'cache.app'], $config['coupon_rate_limit']);
    }

    public function testTheCouponRateLimitIntervalMustBeADuration(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class, 'coupon_rate_limit' => ['interval' => 'soon']]]);
    }

    public function testReceiptsDownloadsAndEmailsHaveDefaults(): void
    {
        $config = (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class]]);

        self::assertSame(['seller_name' => null, 'seller_address' => [], 'vat_number' => null, 'vat_rate' => 0.0, 'vat_wording' => null, 'page_path' => '/account/orders/{id}/receipt'], $config['receipt']);
        self::assertSame(['storage' => null, 'link_lifetime' => 300, 'page_path' => '/account/orders/{id}'], $config['downloads']);
        self::assertSame(['enabled' => true, 'admin_recipients' => []], $config['emails']);
    }

    public function test_the_sender_is_not_a_bundle_setting(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Unrecognized option "from" under "silverback_ecommerce.emails"');

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class, 'emails' => ['from' => 'Shop <shop@example.com>']]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidPagePaths(): iterable
    {
        yield 'a receipt path without a leading slash' => [['receipt' => ['page_path' => 'account/receipt']]];
        yield 'a receipt path to another host' => [['receipt' => ['page_path' => '//evil.example.com/{id}']]];
        yield 'a downloads URL' => [['downloads' => ['page_path' => 'https://evil.example.com/downloads']]];
        yield 'a payment return URL' => [['payment' => ['return_path' => 'https://evil.example.com/checkout']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidPagePaths')]
    public function testPagePathsMustBePathsOnTheAppOrigin(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class] + $config]);
    }

    public function testADownloadLinkLastsBetweenTenSecondsAndAnHour(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(self::configuration(), [['customer_class' => User::class, 'product_class' => Product::class, 'downloads' => ['link_lifetime' => 7200]]]);
    }

    public function testOrderEmailsAreSentUnlessDisabled(): void
    {
        self::assertTrue(self::load([])->hasDefinition(OrderEmailListener::class));
        self::assertFalse(self::load(['emails' => ['enabled' => false]])->hasDefinition(OrderEmailListener::class));
        self::assertTrue(self::load([])->getParameter('silverback_ecommerce.emails.enabled'));
        self::assertFalse(self::load(['emails' => ['enabled' => false]])->getParameter('silverback_ecommerce.emails.enabled'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function load(array $config): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new SilverbackEcommerceBundle())->getContainerExtension();
        \assert(null !== $extension);
        $extension->load([['customer_class' => User::class, 'product_class' => Product::class] + $config], $builder);

        return $builder;
    }

    private static function configuration(): ConfigurationInterface
    {
        $configuration = (new SilverbackEcommerceBundle())->getContainerExtension()?->getConfiguration([], new ContainerBuilder());
        \assert($configuration instanceof ConfigurationInterface);

        return $configuration;
    }

    /**
     * @return array{list<array<string, mixed>>, list<string>}
     */
    private static function prependedCwaMappings(bool $withApiComponents, string $cwaDir): array
    {
        $builder = new ContainerBuilder();
        $extension = (new SilverbackEcommerceBundle())->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);
        if ($withApiComponents) {
            $builder->registerExtension(new class extends Extension {
                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return 'silverback_api_components';
                }
            });
        }
        $extension->prepend($builder);

        $mappings = [];
        foreach ($builder->getExtensionConfig('doctrine') as $config) {
            foreach ($config['orm']['mappings'] ?? [] as $mapping) {
                if ($cwaDir === ($mapping['dir'] ?? null)) {
                    $mappings[] = $mapping;
                }
            }
        }
        $paths = [];
        foreach ($builder->getExtensionConfig('api_platform') as $config) {
            $paths = [...$paths, ...array_values(array_filter($config['mapping']['paths'] ?? [], static fn (string $path): bool => $cwaDir === $path))];
        }

        return [$mappings, $paths];
    }
}
