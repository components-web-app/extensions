<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional;

use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Silverback\ApiComponentsBundle\Entity\Core\Layout;
use Silverback\ApiComponentsBundle\Entity\Core\Page;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Silverback\EcommerceOpayoBundle\OpayoGatewayFactory;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Catalogue\TestProductLinks;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Coupon\TestCouponUsage;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Doctrine\OrderSequenceRace;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Download\TestDownloadAccess;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Flysystem\TestStorage;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\RateLimiter\TestLimiterStorage;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\RawMessage;

abstract class FunctionalTestCase extends ApiTestCase
{
    protected const array ADMIN = ['auth_basic' => ['admin', 'admin']];
    protected const array CUSTOMER = ['auth_basic' => ['customer', 'customer']];
    protected const array OTHER_CUSTOMER = ['auth_basic' => ['other', 'other']];
    protected const string OPAYO_CARD = 'card';
    protected const string OPAYO_PAYPAL = 'paypal';
    protected const array DETACHED_USER = ['headers' => ['X-Test-Detach-User' => '1']];

    protected static ?bool $alwaysBootKernel = false;

    protected const string PRODUCTS = '/page_data/products';

    private static bool $schemaCreated = false;

    private static string $productTemplate = '';

    protected function setUp(): void
    {
        parent::setUp();
        StaticDriver::setKeepStaticConnections(true);
        self::createSchemaOnce();
        StaticDriver::beginTransaction();
    }

    protected function tearDown(): void
    {
        StaticDriver::rollBack();
        TestCouponUsage::reset();
        OpayoMock::reset();
        FakeProvider::reset();
        TestLogger::reset();
        EventRecorder::reset();
        OrderSequenceRace::reset();
        TestLimiterStorage::reset();
        TestDownloadAccess::reset();
        TestProductLinks::reset();
        TestStorage::reset();
        parent::tearDown();
    }

    /**
     * The emails sent since the last request began. Symfony 8.2's getMailerMessages() returns every request's.
     *
     * @return list<RawMessage>
     */
    protected static function lastEmails(): array
    {
        $listener = static::getContainer()->get('mailer.message_logger_listener');
        \assert($listener instanceof MessageLoggerListener);

        return array_values($listener->getEvents()->getMessages());
    }

    /**
     * @param array<string, mixed> $kernelOptions
     * @param array<string, mixed> $defaultOptions
     */
    protected static function createClient(array $kernelOptions = [], array $defaultOptions = []): Client
    {
        return parent::createClient($kernelOptions, $defaultOptions + ['base_uri' => 'http://example.com']);
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>
     */
    protected static function postAsAdmin(Client $client, string $uri, array $json): array
    {
        $response = $client->request('POST', $uri, self::ADMIN + ['json' => $json]);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    /**
     * Product page data reachable without a route, on the test product template.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected static function postProduct(Client $client, array $fields): array
    {
        return self::postAsAdmin($client, self::PRODUCTS, $fields + ['page' => self::$productTemplate, 'isReachableWithoutRoute' => true]);
    }

    protected static function productTemplate(): Page
    {
        $page = static::getContainer()->get(IriConverterInterface::class)->getResourceFromIri(self::$productTemplate);
        \assert($page instanceof Page);

        return $page;
    }

    private static function createSchemaOnce(): void
    {
        if (self::$schemaCreated) {
            return;
        }
        static::bootKernel();
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);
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
        $manager->persist(new User('customer', 'customer'));
        $manager->persist(new User('other', 'other'));
        $configurator = static::getContainer()->get(PaymentMethodConfigurator::class);
        \assert($configurator instanceof PaymentMethodConfigurator);
        foreach ([[self::OPAYO_CARD, 'Card', PaymentMethodKind::Card, 0], [self::OPAYO_PAYPAL, 'PayPal', PaymentMethodKind::PayPal, 1]] as [$code, $name, $kind, $position]) {
            $method = new PaymentMethod();
            $method->setCode($code);
            $method->setName($name);
            $method->setGatewayFactory(OpayoGatewayFactory::NAME);
            $method->setKind($kind);
            $method->setPosition($position);
            $method->setGatewayConfig(['vendorName' => 'testvendor', 'integrationKey' => 'test-integration-key', 'integrationPassword' => 'test-integration-password', 'sandbox' => true]);
            $configurator->apply($method);
            $manager->persist($method);
        }
        $manager->flush();
        self::$productTemplate = (string) static::getContainer()->get(IriConverterInterface::class)->getIriFromResource($page);
        StaticDriver::commit();
        self::$schemaCreated = true;
        static::ensureKernelShutdown();
    }
}
