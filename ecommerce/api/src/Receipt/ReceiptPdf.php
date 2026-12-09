<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Receipt;

use Dompdf\Dompdf;
use Dompdf\Options;
use Silverback\EcommerceBundle\Model\Receipt;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * An order's receipt, and each of its refunds' own receipts (numbered from 1), as PDFs. A receipt stays as issued.
 */
final readonly class ReceiptPdf
{
    /**
     * @param array{website_name?: ?string, email_logo?: ?string, email_logo_width?: ?int} $emailContext
     */
    public function __construct(
        private Environment $twig,
        #[Autowire(param: 'silverback_ecommerce.emails.context')]
        private array $emailContext,
        #[Autowire(param: 'silverback_ecommerce.reports.timezone')]
        private string $timezone,
        #[Autowire(param: 'kernel.default_locale')]
        private string $locale,
    ) {
    }

    public static function number(Receipt $receipt, ?int $refund): string
    {
        return null === $refund ? $receipt->number : $receipt->refunds[$refund - 1]['number'];
    }

    public function render(Receipt $receipt, ?int $refund = null): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontCache(sys_get_temp_dir());
        $options->setTempDir(sys_get_temp_dir());
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($receipt, $refund), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function html(Receipt $receipt, ?int $refund): string
    {
        $refunded = null === $refund ? null : $receipt->refunds[$refund - 1] ?? throw new \LogicException('The order has no such refund.');
        $country = $receipt->billingAddress['country'] ?? null;

        return $this->twig->render('@SilverbackEcommerce/receipt/receipt.html.twig', [
            'receipt' => $receipt,
            'refund' => $refunded,
            'number' => self::number($receipt, $refund),
            'issued_at' => null === $refunded ? $receipt->paidAt : $refunded['refundedAt'],
            'timezone' => $this->timezone,
            'country' => null === $country || '' === $country ? null : \Locale::getDisplayRegion('-' . $country, $this->locale),
            'website_name' => $this->emailContext['website_name'] ?? null,
            'logo' => $this->logo(),
            'logo_width' => $this->emailContext['email_logo_width'] ?? null,
        ]);
    }

    private function logo(): ?string
    {
        $logo = $this->emailContext['email_logo'] ?? null;
        if (null === $logo || 1 !== preg_match('/\.(png|jpe?g)$/i', $logo, $type) || !$this->twig->getLoader()->exists($logo)) {
            return null;
        }

        return \sprintf('data:image/%s;base64,%s', 'png' === strtolower($type[1]) ? 'png' : 'jpeg', base64_encode($this->twig->getLoader()->getSourceContext($logo)->getCode()));
    }
}
