<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Basket;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class PruneGuestBasketsCommandTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_guest_baskets_older_than_30_days_are_deleted_with_their_lines(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $stale = self::createBasket($client);
        self::addLine($client, $stale, $variant, 1);
        self::forgetCookies($client);
        $recent = self::createBasket($client);
        self::forgetCookies($client);
        $customer = self::createBasket($client, self::CUSTOMER);
        self::setCreatedAt($stale, '-31 days');
        self::setCreatedAt($recent, '-29 days');
        self::setCreatedAt($customer, '-31 days');

        $tester = new CommandTester((new Application(static::$kernel))->find('ecommerce:baskets:prune'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Deleted 1 guest basket created more than 30 days ago.', $tester->getDisplay());
        $manager = self::entityManager();
        $manager->clear();
        self::assertNull($manager->find(Basket::class, self::id($stale)));
        self::assertNotNull($manager->find(Basket::class, self::id($recent)));
        self::assertNotNull($manager->find(Basket::class, self::id($customer)));
        self::assertSame(0, $manager->getRepository(BasketLine::class)->count([]));
    }

    /**
     * @param array<string, mixed> $basket
     */
    private static function setCreatedAt(array $basket, string $when): void
    {
        self::entityManager()->createQueryBuilder()
            ->update(Basket::class, 'basket')
            ->set('basket.createdAt', ':created_at')
            ->where('basket.id = :id')
            ->setParameter('created_at', new \DateTimeImmutable($when), 'datetime_immutable')
            ->setParameter('id', self::id($basket), 'uuid')
            ->getQuery()
            ->execute();
    }

    /**
     * @param array<string, mixed> $basket
     */
    private static function id(array $basket): string
    {
        return basename($basket['@id']);
    }

    private static function entityManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
