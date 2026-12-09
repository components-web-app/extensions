<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use Doctrine\DBAL\Connection;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

class PaymentMethodApiTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    public function testAnAdminCreatesAMethodAndSeesItsSettingsButOnlyWhetherEachSecretIsSet(): void
    {
        $client = static::createClient();

        $created = self::createFakeMethod($client);

        self::assertSame(
            ['code' => 'fake-card', 'name' => 'Fake card', 'description' => 'Pay by fake card.', 'instructions' => 'Your fake card is charged at once.', 'position' => 5, 'enabled' => true, 'gatewayFactory' => 'fake', 'kind' => 'card'],
            array_intersect_key($created, array_flip(['code', 'name', 'description', 'instructions', 'position', 'enabled', 'gatewayFactory', 'kind'])),
        );
        self::assertSame(['apiKey' => ['set' => true], 'webhookSecret' => ['set' => false], 'publicKey' => 'pk_fake', 'sandbox' => true, 'merchantId' => 'M-1', 'retries' => null], $created['gatewayConfig']);
        self::assertSame(['publicKey' => 'pk_fake', 'sandbox' => true], $created['publicConfig']);
        self::assertStringNotContainsString(FakeProvider::API_KEY, json_encode($created, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(FakeProvider::API_KEY, $client->request('GET', $created['@id'], self::ADMIN)->getContent());
    }

    public function testTheCheckoutListShowsEnabledMethodsByPositionWithPublicFieldsOnly(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client, 'fake-first', ['position' => -10]);
        self::createFakeMethod($client, 'fake-off', ['position' => -20, 'enabled' => false]);

        foreach ([[], self::CUSTOMER] as $auth) {
            $response = $client->request('GET', '/payment_methods', $auth);
            self::assertResponseIsSuccessful();
            $members = $response->toArray()['member'];
            self::assertSame(['fake-first', 'card', 'paypal'], array_column($members, 'code'));
            self::assertSame(['@id', '@type', 'code', 'name', 'description', 'gatewayFactory', 'kind', '_metadata', 'publicConfig'], array_keys($members[0]));
            self::assertSame(['publicKey' => 'pk_fake', 'sandbox' => true], $members[0]['publicConfig']);
            self::assertSame(['publicKey' => null, 'sandbox' => true], $members[1]['publicConfig']);
            self::assertSame(['no-store', 'private'], self::directives($response));
            self::assertStringNotContainsString(FakeProvider::API_KEY, $response->getContent());
            self::assertStringNotContainsString('M-1', $response->getContent());
            self::assertStringNotContainsString('testvendor', $response->getContent());
        }

        self::assertSame(['fake-off', 'fake-first', 'card', 'paypal'], array_column($client->request('GET', '/payment_methods', self::ADMIN)->toArray()['member'], 'code'));
    }

    public function testTheAdminListIsSearchedByNameAndSortedByPositionOrName(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        self::createOfflineMethod($client);
        $codes = static fn (string $query): array => array_values(array_intersect(array_column($client->request('GET', '/payment_methods'.$query, self::ADMIN)->toArray()['member'], 'code'), ['fake-card', 'bank']));

        self::assertSame(['fake-card'], $codes('?search=fake'));
        self::assertSame(['bank'], $codes('?search=TRANSFER'));
        self::assertSame(['bank', 'fake-card'], $codes('?order[position]=asc'));
        self::assertSame(['bank', 'fake-card'], $codes('?order[name]=asc'));
        self::assertSame(['fake-card', 'bank'], $codes('?order[name]=desc'));
        $client->request('GET', '/payment_methods?order[name]=sideways', self::ADMIN);
        self::assertResponseStatusCodeSame(422);
    }

    public function testADisabledMethodIsNotFoundExceptByAdmins(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client, extra: ['enabled' => false]);

        $client->request('GET', $method['@id']);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $method['@id'], self::ADMIN);
        self::assertResponseIsSuccessful();
    }

    public function testOnlyAdminsWriteMethods(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);
        $body = ['code' => 'other', 'name' => 'Other', 'gatewayFactory' => 'offline', 'kind' => 'offline'];

        $client->request('POST', '/payment_methods', ['json' => $body]);
        self::assertResponseStatusCodeSame(401);
        $client->request('POST', '/payment_methods', self::CUSTOMER + ['json' => $body]);
        self::assertResponseStatusCodeSame(403);
        $client->request('PATCH', $method['@id'], self::CUSTOMER + self::MERGE_PATCH + ['json' => ['name' => 'Mine']]);
        self::assertResponseStatusCodeSame(403);
        $client->request('DELETE', $method['@id'], self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', $method['@id'] . '/test-connection', self::CUSTOMER + ['json' => []]);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/payment_gateways', self::CUSTOMER);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnUnknownGatewayAnUnsupportedKindAndEachBadSettingAre422s(): void
    {
        $client = static::createClient();

        $unknown = $client->request('POST', '/payment_methods', self::ADMIN + ['json' => ['code' => 'x', 'name' => 'X', 'gatewayFactory' => 'stripe', 'kind' => 'card']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['gatewayFactory', 'No payment gateway named "stripe" is installed.']], self::violations($unknown));

        $bad = $client->request('POST', '/payment_methods', self::ADMIN + ['json' => [
            'code' => 'x', 'name' => 'X', 'gatewayFactory' => FakeGatewayFactory::NAME, 'kind' => 'google_pay',
            'gatewayConfig' => ['sandbox' => 'yes', 'retries' => '3', 'colour' => 'red'],
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([
            ['kind', 'The Fake gateway does not take google_pay payments.'],
            ['gatewayConfig.sandbox', 'This value should be of type bool.'],
            ['gatewayConfig.retries', 'This value should be of type int.'],
            ['gatewayConfig.colour', 'colour is not a setting of the Fake gateway.'],
            ['gatewayConfig.apiKey', 'This value should not be blank.'],
        ], self::violations($bad));
        self::assertSame(['card', 'paypal'], array_column($client->request('GET', '/payment_methods', self::ADMIN)->toArray()['member'], 'code'));
    }

    public function testACodeIsUniqueSlugLikeAndCannotChange(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);

        $client->request('POST', '/payment_methods', self::ADMIN + ['json' => ['code' => 'fake-card', 'name' => 'Again', 'gatewayFactory' => 'offline', 'kind' => 'offline']]);
        self::assertResponseStatusCodeSame(422);
        $response = $client->request('POST', '/payment_methods', self::ADMIN + ['json' => ['code' => 'Bank Transfer', 'name' => 'Bank', 'gatewayFactory' => 'offline', 'kind' => 'offline']]);
        self::assertSame(['code'], array_column(self::violations($response), 0));

        $patched = $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['code' => 'renamed', 'name' => 'Renamed']])->toArray();
        self::assertSame(['fake-card', 'Renamed'], [$patched['code'], $patched['name']]);
    }

    public function testAWriteThatOmitsASecretKeepsItAndNullClearsAnOptionalOne(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client, extra: ['gatewayConfig' => ['apiKey' => FakeProvider::API_KEY, 'webhookSecret' => 'whsec_123', 'merchantId' => 'M-1']]);
        $before = self::paymentMethod('fake-card')->getSealedSecrets();

        $patched = $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['gatewayConfig' => ['webhookSecret' => null, 'merchantId' => 'M-2']]])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['set' => true], $patched['gatewayConfig']['apiKey']);
        self::assertSame(['set' => false], $patched['gatewayConfig']['webhookSecret']);
        self::assertSame('M-2', $patched['gatewayConfig']['merchantId']);
        self::assertSame(['apiKey' => $before['apiKey']], self::paymentMethod('fake-card')->getSealedSecrets());

        $response = $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['gatewayConfig' => ['apiKey' => null]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['gatewayConfig.apiKey', 'This value should not be blank.']], self::violations($response));

        $replaced = $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['gatewayConfig' => ['apiKey' => FakeProvider::GOOD_KEY]]]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString(FakeProvider::GOOD_KEY, $replaced->getContent());
        self::assertNotSame($before['apiKey'], self::paymentMethod('fake-card')->getSealedSecrets()['apiKey']);
    }

    public function testSecretsAreNeverStoredOrLoggedInPlainText(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client, extra: ['gatewayConfig' => ['apiKey' => FakeProvider::API_KEY, 'webhookSecret' => 'whsec_plaintext_123']]);
        $client->request('POST', $method['@id'] . '/test-connection', self::ADMIN + ['json' => []]);
        $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['gatewayConfig' => ['retries' => 'x']]]);

        $connection = static::getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $database = json_encode($connection->fetchAllAssociative('SELECT * FROM ecommerce_payment_method'), \JSON_THROW_ON_ERROR);
        $logs = self::logText();
        foreach ([FakeProvider::API_KEY, 'whsec_plaintext_123', 'test-integration-password', 'test-integration-key'] as $secret) {
            self::assertStringNotContainsString($secret, $database);
            self::assertStringNotContainsString($secret, $logs);
        }
        self::assertStringContainsString('v1:', $database);
    }

    public function testTestConnectionReportsTheOutcomeWithoutTheSecret(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);

        $failed = $client->request('POST', $method['@id'] . '/test-connection', self::ADMIN + ['json' => []]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['ok' => false, 'message' => 'The fake provider refused the API key.'], array_diff_key($failed->toArray(), ['@context' => 1, '@id' => 1, '@type' => 1]));
        self::assertSame(['no-store', 'private'], self::directives($failed));

        $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['gatewayConfig' => ['apiKey' => FakeProvider::GOOD_KEY]]]);
        $ok = $client->request('POST', $method['@id'] . '/test-connection', self::ADMIN + ['json' => []])->toArray();
        self::assertTrue($ok['ok']);
        self::assertStringNotContainsString(FakeProvider::GOOD_KEY, json_encode($ok, \JSON_THROW_ON_ERROR));
    }

    public function testAGatewayWithoutAConnectionTestIsAConflict(): void
    {
        $client = static::createClient();
        $method = self::postAsAdmin($client, '/payment_methods', ['code' => 'bank', 'name' => 'Bank transfer', 'gatewayFactory' => 'offline', 'kind' => 'offline']);

        $client->request('POST', $method['@id'] . '/test-connection', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testAnUnusedMethodIsDeletedAndOneWithPaymentsIsKeptForItsHistory(): void
    {
        $client = static::createClient();
        $unused = self::createFakeMethod($client, 'fake-unused');
        $used = self::createFakeMethod($client);
        $order = self::placeOrder($client);
        self::startWith($order, 'fake-card', ['outcome' => 'paid']);

        $client->request('DELETE', $unused['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(204);
        $refused = $client->request('DELETE', $used['@id'], self::ADMIN);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['', 'This payment method has payments, so it cannot be deleted. Disable it instead.']], self::violations($refused));
        $client->request('GET', $used['@id'], self::ADMIN);
        self::assertResponseIsSuccessful();
    }

    public function testAdminsListTheInstalledGatewaysWithTheirSettings(): void
    {
        $client = static::createClient();

        $response = $client->request('GET', '/payment_gateways', self::ADMIN);

        self::assertResponseIsSuccessful();
        $gateways = [];
        foreach ($response->toArray()['member'] as $gateway) {
            $gateways[$gateway['name']] = $gateway;
        }
        self::assertSame([FakeGatewayFactory::NAME, 'offline'], array_keys($gateways));
        self::assertSame(['Offline / bank transfer', ['offline'], []], [$gateways['offline']['label'], $gateways['offline']['kinds'], $gateways['offline']['configFields']]);
        self::assertSame(['card', 'paypal', 'apple_pay'], $gateways['fake']['kinds']);
        self::assertSame(
            ['name' => 'apiKey', 'label' => 'API key', 'type' => 'string', 'required' => true, 'secret' => true, 'public' => false, 'kinds' => []],
            $gateways['fake']['configFields'][0],
        );
        self::assertSame(
            ['name' => 'applePayDomainAssociation', 'label' => 'applePayDomainAssociation', 'type' => 'text', 'required' => false, 'secret' => false, 'public' => false, 'kinds' => ['apple_pay']],
            $gateways['fake']['configFields'][6],
        );
        self::assertSame(['no-store', 'private'], self::directives($response));
    }

    public function testAMethodWithNoSecretsIsSavedWithoutASecretsKeyButASecretNeedsOne(): void
    {
        $client = static::createClient();
        $_SERVER['TEST_SECRETS_KEY'] = 'not-a-key';
        try {
            self::postAsAdmin($client, '/payment_methods', ['code' => 'bank', 'name' => 'Bank transfer', 'gatewayFactory' => 'offline', 'kind' => 'offline']);
            $client->request('GET', '/payment_methods');
            self::assertResponseIsSuccessful();
            $response = $client->request('POST', '/payment_methods', self::ADMIN + ['json' => ['code' => 'fake', 'name' => 'Fake', 'gatewayFactory' => FakeGatewayFactory::NAME, 'kind' => 'card', 'gatewayConfig' => ['apiKey' => FakeProvider::API_KEY]]]);
        } finally {
            unset($_SERVER['TEST_SECRETS_KEY']);
        }

        self::assertResponseStatusCodeSame(500);
        self::assertStringNotContainsString(FakeProvider::API_KEY, $response->getContent(false));
        self::assertStringNotContainsString(FakeProvider::API_KEY, self::logText());
        self::assertSame(['bank', 'card', 'paypal'], array_column($client->request('GET', '/payment_methods', self::ADMIN)->toArray()['member'], 'code'));
    }

    public function testPrepareGivesTheMethodsClientDataToTheOrdersCustomerOnly(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $client->request('POST', $order['@id'] . '/payments/prepare', self::OTHER_CUSTOMER + ['json' => ['method' => 'fake-card']]);
        self::assertResponseStatusCodeSame(404);
        $response = $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'fake-card']]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['method' => 'fake-card', 'clientData' => ['publicKey' => 'pk_fake', 'session' => 'fake-session-' . $order['number']]], array_diff_key($response->toArray(), ['@context' => 1, '@id' => 1, '@type' => 1]));
        self::assertSame(['no-store', 'private'], self::directives($response));
        self::assertSame(['prepare'], FakeProvider::callNames());
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);
    }

    public function testPrepareRefusesAnUnknownOrDisabledMethodAndReportsAnUnreachableProvider(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $unknown = $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'bitcoin']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['method', 'This payment method is not available.']], self::violations($unknown));

        FakeProvider::$unreachable = true;
        $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'fake-card']]);
        self::assertResponseStatusCodeSame(502);

        $client->request('PATCH', $method['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['enabled' => false]]);
        $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'fake-card']]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAMethodWithoutAPrepareStepHasEmptyClientData(): void
    {
        $client = static::createClient();
        self::postAsAdmin($client, '/payment_methods', ['code' => 'bank', 'name' => 'Bank transfer', 'gatewayFactory' => 'offline', 'kind' => 'offline']);
        $order = self::placeOrder($client);

        $response = $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'bank']]);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('"clientData":{}', $response->getContent());
    }

    /**
     * @return list<array{string, string}>
     */
    private static function violations(ResponseInterface $response): array
    {
        return array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations'] ?? []);
    }

    /**
     * @return list<string>
     */
    private static function directives(ResponseInterface $response): array
    {
        $directives = array_map('trim', explode(',', $response->getHeaders(false)['cache-control'][0]));
        sort($directives);

        return $directives;
    }
}
