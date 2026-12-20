<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue\Product;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Yaml\Yaml;

return static function (ContainerConfigurator $container): void {
    $appOrigin = '%env(default:test_app_origin:TEST_APP_ORIGIN)%';
    $installed = __DIR__ . '/../../../../../../install/api/config/packages/silverback_ecommerce.yaml';
    if ('install' === $container->env() && is_file($installed)) {
        $settings = Yaml::parseFile($installed);
        foreach ($settings['parameters'] ?? [] as $name => $value) {
            $container->parameters()->set($name, $value);
        }
        $appOrigin = $settings['silverback_ecommerce']['app_origin'] ?? '%env(default::ECOMMERCE_APP_ORIGIN)%';
    }
    $container->parameters()
        ->set('test_app_origin', 'https://app.example.com')
        ->set('test_true', true)
        ->set('test_false', false)
        ->set('test_secrets_key', 'dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHQ=');
    $container->extension('silverback_ecommerce', [
        'currency' => 'EUR',
        'product_class' => 'install' === $container->env() ? 'App\\Entity\\ProductPageData' : Product::class,
        'order_number_prefix' => 'TEST-',
        'app_origin' => $appOrigin,
        'checkout' => [
            'require_immediate_access_consent' => '%env(bool:default:test_true:TEST_REQUIRE_IMMEDIATE_ACCESS_CONSENT)%',
            'require_terms_acceptance' => '%env(bool:default:test_false:TEST_REQUIRE_TERMS_ACCEPTANCE)%',
        ],
        'receipt' => [
            'seller_name' => 'Test Books Ltd',
            'seller_address' => ['1 Test Street', 'London', 'EC1A 1AA', 'United Kingdom'],
            'vat_number' => 'GB123456789',
            'vat_wording' => 'VAT: zero-rated',
        ],
        'downloads' => [
            'storage' => 'test.downloads.storage',
        ],
        'emails' => [
            'admin_recipients' => ['orders@example.com', 'owner@example.com'],
        ],
        'secrets_key' => '%env(default:test_secrets_key:TEST_SECRETS_KEY)%',
        'reports' => [
            'timezone' => 'Europe/London',
        ],
    ]);
};
