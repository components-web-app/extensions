<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Review;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\ReviewRequestState;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue\TestProductLinks;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Review\TestReviewRequestSender;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ReviewRequestCommandTest extends FunctionalTestCase
{
    use ClockSensitiveTrait;
    use DownloadTrait;

    private const string NOW = '2026-11-25 10:00:00';

    protected function tearDown(): void
    {
        TestReviewRequestSender::reset();
        parent::tearDown();
    }

    public function test_a_paid_order_is_asked_for_a_review_by_email_30_days_after_payment(): void
    {
        $this->catalogue();
        TestProductLinks::link('bee-pdf', null, '/books/bee-handbook');
        self::paid('SYL-1', '2026-10-26 09:00:00', ['bee-pdf', 'abc-pdf']);
        self::paid('SYL-2', '2026-10-26 11:00:00', ['bee-pdf']);
        self::mockTime(self::NOW);

        $tester = self::requestReviews();

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Asked for reviews of 1 orders.', $tester->getDisplay());
        self::assertEquals([ReviewRequestState::Sent, new \DateTimeImmutable(self::NOW)], self::reviewRequest('SYL-1'));
        self::assertSame(ReviewRequestState::Pending, self::reviewRequest('SYL-2')[0]);
        $emails = self::lastEmails();
        self::assertCount(1, $emails);
        $email = $emails[0];
        \assert($email instanceof TemplatedEmail);
        self::assertSame('customer@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('How did you find your books?', $email->getSubject());
        self::assertEmailTextBodyContains($email, 'The Beekeeping Handbook');
        self::assertEmailTextBodyContains($email, 'https://app.example.com/books/bee-handbook');
        self::assertEmailTextBodyContains($email, 'Atlas of Coastal Birds');
    }

    public function test_each_order_is_asked_once(): void
    {
        $this->catalogue();
        self::paid('SYL-1', '2026-10-01 09:00:00', ['bee-pdf']);
        self::mockTime(self::NOW);
        self::requestReviews();

        $tester = self::requestReviews();

        self::assertStringContainsString('Asked for reviews of 0 orders.', $tester->getDisplay());
        self::assertCount(1, self::lastEmails());
    }

    public function test_orders_not_paid_or_since_refunded_are_never_asked(): void
    {
        [$client, $bee] = $this->catalogue();
        self::paid('SYL-1', '2026-10-01 09:00:00', ['bee-pdf'], OrderState::Refunded);
        self::unpaidOrder($client, [$bee]);
        self::mockTime(self::NOW);

        $tester = self::requestReviews();

        self::assertStringContainsString('Asked for reviews of 0 orders.', $tester->getDisplay());
        self::assertSame(ReviewRequestState::Pending, self::reviewRequest('SYL-1')[0]);
        self::assertCount(0, self::lastEmails());
    }

    public function test_an_order_paid_more_than_30_days_before_it_was_due_is_not_asked_any_more(): void
    {
        $this->catalogue();
        self::paid('SYL-1', '2026-09-26 09:00:00', ['bee-pdf']);
        self::paid('SYL-2', '2026-09-26 11:00:00', ['bee-pdf']);
        self::mockTime(self::NOW);

        $tester = self::requestReviews();

        self::assertStringContainsString('Asked for reviews of 1 orders.', $tester->getDisplay());
        self::assertStringContainsString('1 orders were too old to ask.', $tester->getDisplay());
        self::assertSame([ReviewRequestState::Skipped, null], self::reviewRequest('SYL-1'));
        self::assertSame(ReviewRequestState::Sent, self::reviewRequest('SYL-2')[0]);
    }

    public function test_the_limit_asks_the_oldest_orders_first(): void
    {
        $this->catalogue();
        self::paid('SYL-2', '2026-10-20 09:00:00', ['bee-pdf']);
        self::paid('SYL-1', '2026-10-10 09:00:00', ['bee-pdf']);
        self::mockTime(self::NOW);

        $tester = self::requestReviews(['--limit' => 1]);

        self::assertStringContainsString('Asked for reviews of 1 orders.', $tester->getDisplay());
        self::assertSame(ReviewRequestState::Sent, self::reviewRequest('SYL-1')[0]);
        self::assertSame(ReviewRequestState::Pending, self::reviewRequest('SYL-2')[0]);
    }

    public function test_an_order_with_nothing_to_review_is_skipped_and_a_failure_is_tried_again_next_time(): void
    {
        $this->catalogue();
        self::paid('SYL-1', '2026-10-10 09:00:00', ['bee-pdf']);
        self::paid('SYL-2', '2026-10-11 09:00:00', ['bee-pdf']);
        self::paid('SYL-3', '2026-10-12 09:00:00', ['bee-pdf']);
        TestReviewRequestSender::nothingToReview('SYL-1');
        TestReviewRequestSender::fail('SYL-2');
        self::mockTime(self::NOW);

        $tester = self::requestReviews();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Asked for reviews of 1 orders.', $tester->getDisplay());
        self::assertSame(ReviewRequestState::Skipped, self::reviewRequest('SYL-1')[0]);
        self::assertSame(ReviewRequestState::Pending, self::reviewRequest('SYL-2')[0]);
        self::assertSame(ReviewRequestState::Sent, self::reviewRequest('SYL-3')[0]);
        self::assertSame(['The review request for order SYL-2 could not be sent.'], array_column(TestLogger::records('error'), 'message'));
    }

    public function test_nothing_is_sent_while_the_sender_is_off(): void
    {
        $this->catalogue();
        self::paid('SYL-1', '2026-10-10 09:00:00', ['bee-pdf']);
        TestReviewRequestSender::switchOff();
        self::mockTime(self::NOW);

        $tester = self::requestReviews();

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Review requests are off.', $tester->getDisplay());
        self::assertSame(ReviewRequestState::Pending, self::reviewRequest('SYL-1')[0]);
    }

    public function test_an_imported_order_is_not_asked_unless_its_snapshot_says_so(): void
    {
        $this->catalogue();
        self::paid('SYL-1', '2026-10-10 09:00:00', ['bee-pdf'], review: null);
        self::paid('SYL-2', '2026-10-10 09:00:00', ['bee-pdf'], review: ReviewRequestState::Sent);

        self::assertSame([ReviewRequestState::Skipped, null], self::reviewRequest('SYL-1'));
        self::assertSame([ReviewRequestState::Sent, null], self::reviewRequest('SYL-2'));
    }

    /**
     * @return array{Client, array<string, mixed>}
     */
    private function catalogue(): array
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        self::createDownloadableVariant($client, 'abc-pdf', 2499, 'ebooks/abc.pdf', 'PDF', 'Atlas of Coastal Birds');

        return [$client, $bee];
    }

    /**
     * @param list<string> $skus
     */
    private static function paid(string $number, string $paidAt, array $skus, OrderState $state = OrderState::Paid, ?ReviewRequestState $review = ReviewRequestState::Pending): void
    {
        $customer = self::entityManager()->getRepository(User::class)->findOneBy(['username' => 'customer']);
        \assert($customer instanceof User);
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);
        $at = new \DateTimeImmutable($paidAt);
        $lines = array_map(static fn (string $sku): OrderLineSnapshot => new OrderLineSnapshot($sku, self::variant($sku)->getProduct()?->getTitle() ?? $sku, 'PDF', 1299, variant: self::variant($sku)), $skus);
        $importer->import(new OrderSnapshot($number, $customer, 'EUR', new BillingAddress(), $at, $at, $lines, new PaymentSnapshot('sylius', $at), $state, OrderState::Refunded === $state ? $at : null, 'customer@example.com', reviewRequest: $review ?? ReviewRequestState::Skipped));
        self::entityManager()->flush();
    }

    private static function variant(string $sku): ProductVariant
    {
        $variant = self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]);
        \assert($variant instanceof ProductVariant);

        return $variant;
    }

    /**
     * @return array{ReviewRequestState, ?\DateTimeImmutable}
     */
    private static function reviewRequest(string $number): array
    {
        self::entityManager()->clear();
        $order = self::entityManager()->getRepository(Order::class)->findOneBy(['number' => $number]);
        \assert($order instanceof Order);

        return [$order->getReviewRequestState(), $order->getReviewRequestedAt()];
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function requestReviews(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('ecommerce:orders:request-reviews'));
        $tester->execute($input);

        return $tester;
    }
}
