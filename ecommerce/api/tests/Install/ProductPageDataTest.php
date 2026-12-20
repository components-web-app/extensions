<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Install;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Test\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Cwa\ApiBundle\Entity\Core\Layout;
use Cwa\ApiBundle\Entity\Core\Page;
use Silverback\EcommerceBundle\Entity\AbstractProduct;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The product page data class that "cwa add ecommerce" copies into a site, booted as the test app's product.
 */
class ProductPageDataTest extends ApiTestCase
{
    public const string INSTALL_DIR = __DIR__ . '/../../../install/api';
    public const string PRODUCT_CLASS = 'App\Entity\ProductPageData';

    private const array ADMIN = ['auth_basic' => ['admin', 'admin']];

    protected static ?bool $alwaysBootKernel = false;

    protected function setUp(): void
    {
        if (!is_dir(self::INSTALL_DIR)) {
            self::markTestSkipped('The install folder is in the extensions repository only.');
        }
    }

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new \AppKernel('install', false);
    }

    public function test_cwa_add_installs_a_product_page_data_class_the_bundle_runs_on(): void
    {
        $file = self::INSTALL_DIR . '/src/Entity/ProductPageData.php';
        self::assertFileExists($file);
        self::assertSame("App\\Entity\\ProductPageData\n", self::installSetting('product_class'));

        $client = static::createClient([], ['base_uri' => 'http://example.com']);
        $client->disableReboot();
        $template = self::seed();

        self::assertTrue(is_subclass_of(self::PRODUCT_CLASS, AbstractProduct::class));
        $manager = self::manager();
        self::assertSame(self::PRODUCT_CLASS, $manager->getClassMetadata(ProductVariant::class)->getAssociationTargetClass('product'));
        self::assertSame('product_page_data', $manager->getClassMetadata(self::PRODUCT_CLASS)->getTableName());

        $iris = static::getContainer()->get(IriConverterInterface::class);
        \assert($iris instanceof IriConverterInterface);
        $products = $iris->getIriFromResource(self::PRODUCT_CLASS, UrlGeneratorInterface::ABS_PATH, new GetCollection());
        $product = $client->request('POST', $products, self::ADMIN + ['json' => ['title' => 'The Book', 'active' => true, 'page' => $template, 'isReachableWithoutRoute' => true]]);
        self::assertResponseStatusCodeSame(201);
        $variant = $client->request('POST', '/product_variants', self::ADMIN + ['json' => ['product' => $product->toArray()['@id'], 'sku' => 'book-pdf', 'format' => 'PDF', 'price' => 1299]]);
        self::assertResponseStatusCodeSame(201);

        $read = $client->request('GET', $product->toArray()['@id'])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['The Book', true, [$variant->toArray()['@id']]], [$read['title'], $read['active'], $read['variants']]);
    }

    public function test_a_new_shop_uses_the_sites_own_address_unless_it_sets_another(): void
    {
        try {
            $_SERVER['BROWSER_SERVER_NAME'] = 'shop.example.com';
            self::assertSame('https://shop.example.com', self::appOrigin());

            $_SERVER['ECOMMERCE_APP_ORIGIN'] = 'https://www.example.com';
            self::assertSame('https://www.example.com', self::appOrigin());
        } finally {
            unset($_SERVER['BROWSER_SERVER_NAME'], $_SERVER['ECOMMERCE_APP_ORIGIN']);
        }
    }

    private static function appOrigin(): string
    {
        static::bootKernel();
        $origin = static::getContainer()->get(AppOrigin::class);
        \assert($origin instanceof AppOrigin);

        return $origin->value();
    }

    private static function installSetting(string $key): string
    {
        $yaml = (string) file_get_contents(self::INSTALL_DIR . '/config/packages/silverback_ecommerce.yaml');
        preg_match('/^    ' . preg_quote($key, '/') . ': (\S+)/m', $yaml, $match);

        return ($match[1] ?? '') . "\n";
    }

    private static function seed(): string
    {
        $manager = self::manager();
        (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $layout = new Layout();
        $layout->reference = 'main';
        $layout->uiComponent = 'Main';
        $page = new Page();
        $page->layout = $layout;
        $page->reference = 'product';
        $page->isTemplate = true;
        $page->uiComponent = 'ProductPage';
        foreach ([$layout, $page] as $resource) {
            $resource->setCreatedAt(new \DateTimeImmutable());
            $resource->setModifiedAt(new \DateTime());
            $manager->persist($resource);
        }
        $manager->persist(new User('admin', 'admin', ['ROLE_ADMIN']));
        $manager->flush();
        $iris = static::getContainer()->get(IriConverterInterface::class);
        \assert($iris instanceof IriConverterInterface);

        return (string) $iris->getIriFromResource($page);
    }

    private static function manager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
