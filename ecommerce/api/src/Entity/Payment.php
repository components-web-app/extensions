<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Serializer\AdminOrderContextBuilder;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_payment')]
#[ORM\Index(fields: ['status', 'requestedAt'])]
class Payment
{
    use IdTrait;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Order $order;

    #[ORM\Column(length: 32)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private string $gateway;

    #[ORM\Column(name: 'method', length: 16, enumType: PaymentMethodKind::class, options: ['default' => 'card'])]
    #[Groups(['order:read'])]
    private PaymentMethodKind $kind;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PaymentMethod $paymentMethod = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $methodCode = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $methodName = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $label = null;

    #[ORM\Column(length: 32, enumType: PaymentStatus::class)]
    #[Groups(['order:read'])]
    private PaymentStatus $status = PaymentStatus::New;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $amount;

    #[ORM\Column(length: 3)]
    #[Groups(['order:read'])]
    private string $currency;

    #[ORM\Column(length: 64, nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $transactionId = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $statusCode = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $statusDetail = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups([AdminOrderContextBuilder::GROUP])]
    private ?string $gatewayMessage = null;

    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $cardType = null;

    #[ORM\Column(length: 4, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $lastFourDigits = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $refundTransactionId = null;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $challengedAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $refundedAt = null;

    public function __construct(Order $order, string $gateway, \DateTimeImmutable $requestedAt, PaymentMethodKind $kind = PaymentMethodKind::Card)
    {
        $this->order = $order;
        $this->gateway = $gateway;
        $this->kind = $kind;
        $this->amount = $order->getTotal();
        $this->currency = $order->getCurrency();
        $this->requestedAt = $requestedAt;
        $order->addPayment($this);
    }

    public static function forMethod(Order $order, PaymentMethod $method, \DateTimeImmutable $requestedAt): self
    {
        $payment = new self($order, $method->getGatewayFactory(), $requestedAt, $method->getKind() ?? throw new \LogicException('A payment method has no kind.'));
        $payment->paymentMethod = $method;
        $payment->methodCode = $method->getCode();
        $payment->methodName = mb_substr($method->getName(), 0, 255);
        $payment->label = $payment->methodName;

        return $payment;
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public static function fromSnapshot(Order $order, PaymentSnapshot $snapshot): self
    {
        $payment = new self($order, $snapshot->gateway, $snapshot->requestedAt, $snapshot->kind);
        $payment->methodCode = $snapshot->methodCode;
        $payment->methodName = null === $snapshot->methodName ? null : mb_substr($snapshot->methodName, 0, 255);
        $payment->status = OrderState::Refunded === $order->getState() ? PaymentStatus::Refunded : PaymentStatus::Succeeded;
        $payment->transactionId = null === $snapshot->transactionId ? null : mb_substr($snapshot->transactionId, 0, 64);
        $payment->describe(null, $snapshot->statusDetail);
        $payment->identify($snapshot->cardType, $snapshot->lastFourDigits);
        $payment->completedAt = $snapshot->completedAt ?? $order->getPaidAt();
        $payment->refundedAt = $order->getRefundedAt();

        return $payment;
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public function correctImported(PaymentMethodKind $kind, ?string $methodCode, ?string $methodName, ?string $cardType, ?string $lastFourDigits, ?string $label): void
    {
        if (null !== $methodCode && ('' === $methodCode || mb_strlen($methodCode) > 64)) {
            throw new \InvalidArgumentException('A payment method code has 1 to 64 characters.');
        }
        $this->kind = $kind;
        $this->methodCode = $methodCode;
        $this->methodName = null === $methodName ? null : mb_substr($methodName, 0, 255);
        $this->cardType = null;
        $this->lastFourDigits = null;
        $this->label = null;
        $this->identify($cardType, $lastFourDigits, $label);
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public function recordImportedRefund(\DateTimeImmutable $refundedAt): void
    {
        $this->status = PaymentStatus::Refunded;
        $this->refundedAt = $refundedAt;
    }

    public function getVendorTxCode(): string
    {
        return (string) $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getGateway(): string
    {
        return $this->gateway;
    }

    public function getKind(): PaymentMethodKind
    {
        return $this->kind;
    }

    public function getPaymentMethod(): ?PaymentMethod
    {
        return $this->paymentMethod;
    }

    public function getMethodCode(): ?string
    {
        return $this->methodCode;
    }

    public function getMethodName(): ?string
    {
        return $this->methodName;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    #[Groups(['order:read'])]
    public function getInstructions(): ?string
    {
        return $this->paymentMethod?->getInstructions();
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @internal the payment's workflow is the only caller
     */
    public function setStatus(PaymentStatus $status, array $context = []): void
    {
        $this->status = $status;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getTransactionId(): ?string
    {
        return $this->transactionId;
    }

    public function setTransactionId(?string $transactionId): void
    {
        $this->transactionId = $transactionId;
    }

    public function getStatusCode(): ?string
    {
        return $this->statusCode;
    }

    public function getStatusDetail(): ?string
    {
        return $this->statusDetail;
    }

    public function describe(?string $statusCode, ?string $statusDetail): void
    {
        $this->statusCode = null === $statusCode ? $this->statusCode : mb_substr($statusCode, 0, 16);
        $this->statusDetail = null === $statusDetail ? $this->statusDetail : mb_substr($statusDetail, 0, 255);
    }

    public function getGatewayMessage(): ?string
    {
        return $this->gatewayMessage;
    }

    public function setGatewayMessage(?string $gatewayMessage): void
    {
        $this->gatewayMessage = null === $gatewayMessage ? null : mb_substr($gatewayMessage, 0, 255);
    }

    public function getCardType(): ?string
    {
        return $this->cardType;
    }

    public function getLastFourDigits(): ?string
    {
        return $this->lastFourDigits;
    }

    public function identify(?string $cardType, ?string $lastFourDigits, ?string $label = null): void
    {
        $this->cardType = null === $cardType ? $this->cardType : mb_substr($cardType, 0, 32);
        if (null !== $lastFourDigits && 1 === preg_match('/\A\d{4}\z/', $lastFourDigits)) {
            $this->lastFourDigits = $lastFourDigits;
        }
        $card = null !== $this->cardType && null !== $this->lastFourDigits ? \sprintf('%s ending %s', $this->cardType, $this->lastFourDigits) : $this->cardType;
        $this->label = mb_substr($label ?? $card ?? $this->label ?? $this->methodName ?? '', 0, 255) ?: null;
    }

    public function getRefundTransactionId(): ?string
    {
        return $this->refundTransactionId;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getChallengedAt(): ?\DateTimeImmutable
    {
        return $this->challengedAt;
    }

    public function markChallengedAt(\DateTimeImmutable $challengedAt): void
    {
        $this->challengedAt = $challengedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function markCompletedAt(\DateTimeImmutable $completedAt): void
    {
        $this->completedAt = $completedAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function markRefunded(?string $refundTransactionId, \DateTimeImmutable $refundedAt): void
    {
        $this->refundTransactionId = $refundTransactionId;
        $this->refundedAt = $refundedAt;
    }
}
