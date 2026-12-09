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

use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class CustomerTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_the_customer_is_kept_in_its_own_table_linked_to_one_user(): void
    {
        static::bootKernel();
        $metadata = self::entityManager()->getClassMetadata(Customer::class);

        self::assertSame('ecommerce_customer', $metadata->getTableName());
        self::assertSame(User::class, $metadata->getAssociationTargetClass('user'));
        self::assertTrue($metadata->isAssociationWithSingleJoinColumn('user'));
        self::assertEquals(['name' => 'user_id', 'unique' => true, 'nullable' => false, 'onDelete' => 'CASCADE'], array_intersect_key((array) $metadata->getAssociationMapping('user')->joinColumns[0], array_flip(['name', 'unique', 'nullable', 'onDelete'])));
    }

    public function test_a_signed_in_users_customer_is_created_on_their_first_basket_and_reused(): void
    {
        $client = static::createClient();
        self::assertSame([], self::customersOf('customer'));

        self::createBasket($client, self::CUSTOMER);
        $client->request('GET', '/baskets/current', self::CUSTOMER);
        self::assertResponseIsSuccessful();

        self::assertCount(1, self::customersOf('customer'));
        self::assertSame([], self::customersOf('other'));
    }

    public function test_reading_the_account_creates_no_customer(): void
    {
        $client = static::createClient();

        $client->request('GET', '/orders', self::OTHER_CUSTOMER);
        self::assertResponseIsSuccessful();
        $client->request('GET', '/downloads', self::OTHER_CUSTOMER);
        self::assertResponseIsSuccessful();

        self::assertSame([], self::customersOf('other'));
    }

    public function test_the_order_belongs_to_the_users_customer_and_takes_its_email_address(): void
    {
        $client = static::createClient();

        $order = self::findOrder(self::placeOrder($client));

        $customer = $order->getCustomer();
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('customer', $customer->getUser()->getUserIdentifier());
        self::assertSame('customer@example.com', $customer->getEmailAddress());
        self::assertSame('customer@example.com', $order->getEmail());
        self::assertSame([$customer->getId()?->toString()], array_map(static fn (Customer $each): ?string => $each->getId()?->toString(), self::customersOf('customer')));
    }

    public function test_an_address_book_entry_creates_the_customer(): void
    {
        $client = static::createClient();

        $client->request('POST', '/customer_addresses', self::OTHER_CUSTOMER + ['json' => self::ADDRESS]);
        self::assertResponseStatusCodeSame(201);

        self::assertCount(1, self::customersOf('other'));
    }

    public function test_a_customer_follows_their_users_email_address(): void
    {
        $user = new User('ada', 'secret');
        $customer = new Customer($user);
        $user->setEmailAddress('augusta@example.com');

        self::assertSame($user, $customer->getUser());
        self::assertSame('augusta@example.com', $customer->getEmailAddress());
        self::assertTrue($customer->isUser($user));
        self::assertFalse($customer->isUser(new User('other', 'secret')));
        self::assertFalse($customer->isUser(null));
    }

    /**
     * @return list<Customer>
     */
    private static function customersOf(string $username): array
    {
        $manager = self::entityManager();
        $manager->clear();

        return $manager->createQueryBuilder()->select('customer')->from(Customer::class, 'customer')
            ->join('customer.user', 'user')->where('user.username = :username')->setParameter('username', $username)
            ->getQuery()->getResult();
    }
}
