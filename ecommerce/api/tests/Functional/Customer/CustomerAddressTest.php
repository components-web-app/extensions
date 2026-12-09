<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Customer;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class CustomerAddressTest extends FunctionalTestCase
{
    use ClockSensitiveTrait;

    private static ?\DateTimeImmutable $now = null;

    private const array ADDRESS = [
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'address1' => '12 St James Square',
        'address2' => null,
        'city' => 'London',
        'postalCode' => 'SW1Y 4JH',
        'country' => 'GB',
        'state' => null,
    ];

    public function test_a_customers_first_address_is_their_default_and_later_ones_are_not(): void
    {
        $client = static::createClient();

        $first = $this->add($client, ['address1' => '1 First Street']);
        self::assertResponseStatusCodeSame(201);
        $second = $this->add($client, ['address1' => '2 Second Street']);

        self::assertTrue($first['default']);
        self::assertFalse($second['default']);
        self::assertEquals(['address1' => '2 Second Street'] + self::ADDRESS, array_intersect_key($second, self::ADDRESS) + array_fill_keys(array_keys(self::ADDRESS), null));
        self::assertSame(['1 First Street', '2 Second Street'], $this->addressLines($client));
    }

    public function test_setting_another_default_leaves_exactly_one(): void
    {
        $client = static::createClient();
        $this->add($client, ['address1' => '1 First Street']);
        $second = $this->add($client, ['address1' => '2 Second Street']);

        $response = $client->request('POST', $second['@id'] . '/default', self::CUSTOMER + ['json' => []]);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($response->toArray()['default']);
        $collection = $client->request('GET', '/customer_addresses', self::CUSTOMER)->toArray()['member'];
        self::assertSame(['2 Second Street' => true, '1 First Street' => false], array_column($collection, 'default', 'address1'));
    }

    public function test_the_default_address_is_listed_first(): void
    {
        $client = static::createClient();
        $this->add($client, ['address1' => '1 First Street']);
        $this->add($client, ['address1' => '2 Second Street']);
        $third = $this->add($client, ['address1' => '3 Third Street']);
        $client->request('POST', $third['@id'] . '/default', self::CUSTOMER + ['json' => []]);

        self::assertSame(['3 Third Street', '1 First Street', '2 Second Street'], $this->addressLines($client));
    }

    public function test_a_customer_edits_and_deletes_their_own_address(): void
    {
        $client = static::createClient();
        $address = $this->add($client);

        $edited = $client->request('PATCH', $address['@id'], self::CUSTOMER + [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['city' => 'Cambridge', 'default' => false],
        ])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Cambridge', $edited['city']);
        self::assertTrue($edited['default'], 'default changes only through its own operation');

        $client->request('DELETE', $address['@id'], self::CUSTOMER);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->addressLines($client));
    }

    public function test_deleting_the_default_makes_the_oldest_remaining_address_the_default(): void
    {
        $client = static::createClient();
        $first = $this->add($client, ['address1' => '1 First Street']);
        $this->add($client, ['address1' => '2 Second Street']);
        $this->add($client, ['address1' => '3 Third Street']);

        $client->request('DELETE', $first['@id'], self::CUSTOMER);

        $collection = $client->request('GET', '/customer_addresses', self::CUSTOMER)->toArray()['member'];
        self::assertSame(['2 Second Street' => true, '3 Third Street' => false], array_column($collection, 'default', 'address1'));
    }

    public function test_an_address_is_validated_like_a_billing_address(): void
    {
        $client = static::createClient();

        $response = $client->request('POST', '/customer_addresses', self::CUSTOMER + ['json' => ['firstName' => ' ', 'country' => 'gb'] + self::ADDRESS]);

        self::assertResponseStatusCodeSame(422);
        $paths = array_column($response->toArray(false)['violations'], 'propertyPath');
        self::assertContains('firstName', $paths);
        self::assertContains('country', $paths);
    }

    public function test_nobody_else_sees_or_changes_a_customers_addresses(): void
    {
        $client = static::createClient();
        $address = $this->add($client);

        foreach ([self::OTHER_CUSTOMER, self::ADMIN] as $auth) {
            self::assertSame([], $client->request('GET', '/customer_addresses', $auth)->toArray()['member']);
            $client->request('GET', $address['@id'], $auth);
            self::assertResponseStatusCodeSame(404);
            $client->request('PATCH', $address['@id'], $auth + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['city' => 'Paris']]);
            self::assertResponseStatusCodeSame(404);
            $client->request('POST', $address['@id'] . '/default', $auth + ['json' => []]);
            self::assertResponseStatusCodeSame(404);
            $client->request('DELETE', $address['@id'], $auth);
            self::assertResponseStatusCodeSame(404);
        }

        $client->request('GET', '/customer_addresses');
        self::assertResponseStatusCodeSame(401);
        $client->request('POST', '/customer_addresses', ['json' => self::ADDRESS]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('London', $client->request('GET', $address['@id'], self::CUSTOMER)->toArray()['city']);
    }

    public function test_the_customer_is_never_shown_or_set_through_the_api(): void
    {
        $client = static::createClient();

        $address = $this->add($client, ['customer' => '/users/someone-else']);

        self::assertArrayNotHasKey('customer', $address);
        self::assertCount(1, $client->request('GET', '/customer_addresses', self::CUSTOMER)->toArray()['member']);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function add(Client $client, array $fields = []): array
    {
        self::mockTime(self::$now = (self::$now ?? new \DateTimeImmutable('2026-11-25 10:00:00'))->modify('+1 minute'));

        return $client->request('POST', '/customer_addresses', self::CUSTOMER + ['json' => $fields + self::ADDRESS])->toArray();
    }

    /**
     * @return list<string>
     */
    private function addressLines(Client $client): array
    {
        return array_column($client->request('GET', '/customer_addresses', self::CUSTOMER)->toArray()['member'], 'address1');
    }
}
