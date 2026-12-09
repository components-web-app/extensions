<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Review;

use Silverback\EcommerceBundle\DependencyInjection\EmailContextPass;
use Silverback\EcommerceBundle\Email\OrderMailer;
use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class MailerReviewRequestSender implements ReviewRequestSenderInterface
{
    /**
     * @param array<string, mixed> $emailContext
     */
    public function __construct(
        private MailerInterface $mailer,
        private ReviewableProducts $products,
        #[Autowire(param: 'silverback_ecommerce.emails.enabled')]
        private bool $enabled,
        #[Autowire(param: EmailContextPass::PARAMETER)]
        private array $emailContext,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function send(Order $order): bool
    {
        $email = $order->getEmail();
        $products = $this->products->of($order);
        if (null === $email || [] === $products) {
            return false;
        }
        $message = (new TemplatedEmail())
            ->to(Address::create($email))
            ->subject('How did you find your books?')
            ->htmlTemplate(OrderMailer::TEMPLATES . 'review_request.html.twig')
            ->textTemplate(OrderMailer::TEMPLATES . 'review_request.txt.twig')
            ->context($this->emailContext + ['products' => $products, 'order_number' => $order->getNumber()]);
        $this->mailer->send($message);

        return true;
    }
}
