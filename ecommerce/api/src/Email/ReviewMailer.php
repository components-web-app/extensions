<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Email;

use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\DependencyInjection\EmailContextPass;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Tells the admin recipients about a new review to moderate. A failure is logged and never undoes the review.
 */
final readonly class ReviewMailer
{
    /**
     * @param list<string>         $adminRecipients
     * @param array<string, mixed> $emailContext
     */
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire(param: 'silverback_ecommerce.emails.enabled')]
        private bool $enabled,
        #[Autowire(param: 'silverback_ecommerce.emails.admin_recipients')]
        private array $adminRecipients,
        #[Autowire(param: EmailContextPass::PARAMETER)]
        private array $emailContext,
    ) {
    }

    public function sendNewReviewToAdmins(ProductReview $review): void
    {
        if (!$this->enabled || [] === $this->adminRecipients) {
            return;
        }
        $product = $review->getProduct()?->getTitle() ?? '';
        $email = (new TemplatedEmail())
            ->to(...array_map(static fn (string $address): Address => Address::create($address), $this->adminRecipients))
            ->subject(\sprintf('New review of %s: %d out of 5', $product, $review->getRating()))
            ->htmlTemplate(OrderMailer::TEMPLATES . 'admin_new_review.html.twig')
            ->textTemplate(OrderMailer::TEMPLATES . 'admin_new_review.txt.twig')
            ->context($this->emailContext + ['review' => [
                'id' => (string) $review->getId(),
                'product' => $product,
                'rating' => $review->getRating(),
                'title' => $review->getTitle(),
                'comment' => $review->getComment(),
                'authorName' => $review->getAuthorName(),
                'createdAt' => $review->getCreatedAt(),
            ]]);
        try {
            $this->mailer->send($email);
        } catch (\Throwable $exception) {
            $this->logger->critical('The admin_new_review email could not be sent.', ['review' => (string) $review->getId(), 'exception' => $exception]);
        }
    }
}
