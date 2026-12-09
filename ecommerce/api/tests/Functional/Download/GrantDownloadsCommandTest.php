<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Download;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class GrantDownloadsCommandTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function test_it_grants_the_downloads_of_the_paid_orders_named(): void
    {
        $client = static::createClient();
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf');
        self::imported('SYL-1', 'bee-pdf');
        self::imported('SYL-2', 'abc-pdf');

        $tester = self::grant(['numbers' => ['SYL-1']]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Granted 1 downloads for 1 orders.', $tester->getDisplay());
        self::assertSame([['bee-pdf', 'SYL-1']], array_map(static fn (array $download): array => [$download['sku'], $download['orderNumber']], self::downloads($client)));
    }

    public function test_granting_again_changes_nothing(): void
    {
        $client = static::createClient();
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::imported('SYL-1', 'bee-pdf');
        self::grant(['numbers' => ['SYL-1']]);

        $tester = self::grant(['numbers' => ['SYL-1']]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Granted 0 downloads for 0 orders.', $tester->getDisplay());
        self::assertCount(1, self::downloads($client));
    }

    public function test_all_paid_grants_every_paid_order_and_skips_the_rest(): void
    {
        $client = static::createClient();
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf');
        self::imported('SYL-1', 'bee-pdf');
        self::imported('SYL-2', 'abc-pdf');
        self::imported('SYL-3', 'abc-pdf', OrderState::Refunded);
        self::unpaidOrder($client, [self::createDownloadableVariant($client, 'tide-pdf', 799, 'ebooks/tide.pdf')]);

        $tester = self::grant(['--all-paid' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Granted 2 downloads for 2 orders.', $tester->getDisplay());
        self::assertEqualsCanonicalizing(['SYL-1', 'SYL-2'], array_column(self::downloads($client), 'orderNumber'));
    }

    public function test_an_unknown_or_unpaid_order_is_reported_and_fails_the_command(): void
    {
        $client = static::createClient();
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::imported('SYL-1', 'bee-pdf');
        self::imported('SYL-3', 'bee-pdf', OrderState::Refunded);

        $tester = self::grant(['numbers' => ['SYL-1', 'SYL-3', 'MISSING']]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertStringContainsString('Granted 1 downloads for 1 orders.', $display);
        self::assertStringContainsString('Order SYL-3 is refunded, not paid.', $display);
        self::assertStringContainsString('Order MISSING was not found.', $display);
    }

    public function test_it_needs_order_numbers_or_all_paid(): void
    {
        static::createClient();

        $tester = self::grant([]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
    }

    public function test_order_numbers_cannot_be_combined_with_all_paid(): void
    {
        $client = static::createClient();
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::imported('SYL-1', 'bee-pdf');
        self::imported('SYL-2', 'bee-pdf');

        $tester = self::grant(['numbers' => ['SYL-1'], '--all-paid' => true]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('Give the order numbers or --all-paid, not both.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        self::assertSame([], self::downloads($client));
    }

    public function test_granting_an_order_that_is_not_paid_grants_nothing(): void
    {
        $client = static::createClient();
        $order = self::unpaidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);
        $entitlements = static::getContainer()->get(DownloadEntitlements::class);
        \assert($entitlements instanceof DownloadEntitlements);
        $managed = self::findOrder($order);

        self::assertSame(0, $entitlements->grant($managed));
        self::assertSame(0, $entitlements->countFor($managed));
        self::assertSame([], self::downloads($client));
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function grant(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('ecommerce:downloads:grant'));
        $tester->execute($input);

        return $tester;
    }

    private static function imported(string $number, string $sku, OrderState $state = OrderState::Paid): void
    {
        $variant = self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]);
        $customer = self::entityManager()->getRepository(User::class)->findOneBy(['username' => 'customer']);
        \assert($variant instanceof ProductVariant && $customer instanceof User);
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);
        $paidAt = new \DateTimeImmutable('2021-01-01 10:00:00');

        $importer->import(new OrderSnapshot($number, $customer, 'EUR', new BillingAddress(), $paidAt, $paidAt, [
            new OrderLineSnapshot($sku, $sku, 'PDF', $variant->getPrice(), variant: $variant),
        ], new PaymentSnapshot('sylius', $paidAt), $state, OrderState::Refunded === $state ? $paidAt : null));
        self::entityManager()->flush();
    }
}
