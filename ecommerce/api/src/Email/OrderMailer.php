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
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Model\Receipt;
use Silverback\EcommerceBundle\Money\MoneyFormat;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Silverback\EcommerceBundle\Receipt\ReceiptPdf;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Sends the order emails from the bundle's Twig templates, which a site overrides in
 * templates/bundles/SilverbackEcommerceBundle/email/. Templates get plain data only, so the emails can be queued.
 */
final readonly class OrderMailer
{
    public const string TEMPLATES = '@SilverbackEcommerce/email/';

    /**
     * @param list<string>         $adminRecipients
     * @param array<string, mixed> $emailContext
     */
    public function __construct(
        private MailerInterface $mailer,
        private ReceiptFactory $receipts,
        private ReceiptPdf $pdf,
        private LoggerInterface $logger,
        private DownloadEntitlements $entitlements,
        private AppOrigin $appOrigin,
        #[Autowire(param: 'kernel.default_locale')]
        private string $locale,
        #[Autowire(param: 'silverback_ecommerce.emails.admin_recipients')]
        private array $adminRecipients,
        #[Autowire(param: 'silverback_ecommerce.downloads.page_path')]
        private string $downloadsPath,
        #[Autowire(param: 'silverback_ecommerce.receipt.page_path')]
        private string $receiptPath,
        #[Autowire(param: EmailContextPass::PARAMETER)]
        private array $emailContext,
    ) {
    }

    public function sendOrderConfirmation(Order $order): void
    {
        $email = $order->getEmail();
        if (null === $email) {
            return;
        }
        $receipt = $this->receipts->create($order);
        $this->send('order_confirmation', [$email], \sprintf('Your order %s', $order->getNumber()), [
            'receipt' => $receipt,
            'order_url' => $this->pageUrl($this->downloadsPath, $order),
            'receipt_url' => $this->pageUrl($this->receiptPath, $order),
            'downloads_url' => $this->entitlements->countFor($order, false) > 0 ? $this->pageUrl($this->downloadsPath, $order) : null,
        ], $this->attachment($receipt, null));
    }

    public function sendRefundConfirmation(OrderRefund $refund): void
    {
        $order = $refund->getOrder();
        $email = $order->getEmail();
        if (null === $email) {
            return;
        }
        $receipt = $this->receipts->create($order);
        $this->send('refund_confirmation', [$email], \sprintf('Your refund for order %s', $order->getNumber()), [
            'receipt' => $receipt,
            'receipt_url' => $this->pageUrl($this->receiptPath, $order),
            'refund' => $receipt->refunds[$refund->getNumber() - 1],
            'whole_order' => $refund->getAmount() === $order->getTotal(),
            'downloads_revoked' => $refund->isRemoveDownloads() && $this->entitlements->countFor($order) > 0,
        ], $this->attachment($receipt, $refund->getNumber()));
    }

    public function sendNewOrderToAdmins(Order $order): void
    {
        if ([] === $this->adminRecipients) {
            return;
        }
        $this->send('admin_new_order', $this->adminRecipients, \sprintf('New order %s: %s', $order->getNumber(), MoneyFormat::format($order->getTotal(), $order->getCurrency(), $this->locale)), [
            'receipt' => $this->receipts->create($order),
            'notes' => $order->getNotes(),
        ]);
    }

    public function sendPaymentAlertToAdmins(Payment $payment, string $reason): void
    {
        if ([] === $this->adminRecipients) {
            return;
        }
        $order = $payment->getOrder();
        $this->send('admin_payment_alert', $this->adminRecipients, \sprintf('Payment alert for order %s', $order->getNumber()), [
            'reason' => $reason,
            'order' => [
                'number' => $order->getNumber(),
                'state' => $order->getState()->value,
                'email' => $order->getEmail(),
                'total' => $order->getTotal(),
                'currency' => $order->getCurrency(),
            ],
            'payment' => [
                'id' => $payment->getVendorTxCode(),
                'gateway' => $payment->getGateway(),
                'transactionId' => $payment->getTransactionId(),
                'status' => $payment->getStatus()->value,
                'statusDetail' => $payment->getStatusDetail(),
                'amount' => $payment->getAmount(),
                'currency' => $payment->getCurrency(),
            ],
        ]);
    }

    /**
     * @param list<string>         $to
     * @param array<string, mixed> $context
     */
    private function send(string $template, array $to, string $subject, array $context, ?DataPart $attachment = null): void
    {
        $email = (new TemplatedEmail())
            ->to(...array_map(static fn (string $address): Address => Address::create($address), $to))
            ->subject($subject)
            ->htmlTemplate(self::TEMPLATES . $template . '.html.twig')
            ->textTemplate(self::TEMPLATES . $template . '.txt.twig')
            ->context($context + $this->emailContext);
        if (null !== $attachment) {
            $email->addPart($attachment);
        }
        $this->mailer->send($email);
    }

    private function attachment(Receipt $receipt, ?int $refund): ?DataPart
    {
        try {
            return new DataPart($this->pdf->render($receipt, $refund), ReceiptPdf::number($receipt, $refund) . '.pdf', 'application/pdf');
        } catch (\Throwable $exception) {
            $this->logger->critical('A receipt PDF could not be made, so its email was sent without it.', ['order' => $receipt->number, 'exception' => $exception]);

            return null;
        }
    }

    private function pageUrl(string $path, Order $order): string
    {
        return $this->appOrigin->value() . strtr($path, [
            '{id}' => rawurlencode((string) $order->getId()),
            '{number}' => rawurlencode($order->getNumber()),
        ]);
    }
}
