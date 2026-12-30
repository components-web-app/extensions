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

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\FreeTextQueryFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Cwa\ApiBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Doctrine\DateRangeFilter;
use Silverback\EcommerceBundle\Doctrine\OwnOrdersFilter;
use Silverback\EcommerceBundle\Idempotency\IdempotencyKeyRequirement;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Model\CheckoutInput;
use Silverback\EcommerceBundle\Model\DownloadsGranted;
use Silverback\EcommerceBundle\Model\EmailSent;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentOutcome;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Model\PreparedPayment;
use Silverback\EcommerceBundle\Model\PreparePaymentInput;
use Silverback\EcommerceBundle\Model\Receipt;
use Silverback\EcommerceBundle\Model\RefundInput;
use Silverback\EcommerceBundle\Model\ReviewRequestState;
use Silverback\EcommerceBundle\Model\StartPaymentInput;
use Silverback\EcommerceBundle\State\CheckoutProcessor;
use Silverback\EcommerceBundle\State\MarkOrderPaidProcessor;
use Silverback\EcommerceBundle\State\PreparePaymentProcessor;
use Silverback\EcommerceBundle\State\ReceiptProvider;
use Silverback\EcommerceBundle\State\RefundOrderProcessor;
use Silverback\EcommerceBundle\State\RegrantDownloadsProcessor;
use Silverback\EcommerceBundle\State\ResendOrderConfirmationProcessor;
use Silverback\EcommerceBundle\State\StartPaymentProcessor;
use Silverback\EcommerceBundle\Validator\Iso8601;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_order')]
#[ORM\Index(fields: ['state', 'createdAt'])]
#[ApiResource(
    operations: [
        new GetCollection(
            order: ['createdAt' => 'DESC'],
            parameters: [
                'mine' => new QueryParameter(
                    schema: ['type' => 'boolean'],
                    filter: OwnOrdersFilter::class,
                    description: 'true keeps the requester\'s own orders only, admins included.',
                    constraints: [new Assert\Choice(choices: ['true', 'false', '1', '0'], message: 'Use true or false.')],
                ),
                'state' => new QueryParameter(
                    schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::STATES]],
                    filter: new ExactFilter(),
                    property: 'state',
                    description: 'Keeps the orders in any of these states.',
                    constraints: [new Assert\All([new Assert\Choice(choices: self::STATES, message: 'Use awaiting_payment, paid, cancelled or refunded.')])],
                    castToArray: true,
                ),
                'number' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new ExactFilter(),
                    property: 'number',
                    description: 'Keeps the order with exactly this number.',
                    constraints: [new Assert\Type('string')],
                ),
                'search' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new FreeTextQueryFilter(new OrFilter(new PartialSearchFilter())),
                    properties: ['number', 'email'],
                    description: 'Matches part of the order number or the email address, whatever the case.',
                    constraints: [new Assert\Type('string')],
                ),
                'createdAt' => new QueryParameter(
                    schema: ['type' => 'object', 'properties' => ['after' => ['type' => 'string', 'format' => 'date-time'], 'before' => ['type' => 'string', 'format' => 'date-time']]],
                    filter: new DateRangeFilter(),
                    property: 'createdAt',
                    description: 'createdAt[after] and createdAt[before], both inclusive, as ISO 8601 dates or dates and times.',
                    constraints: [new Assert\Collection(
                        fields: [
                            'after' => new Assert\Optional([new Iso8601()]),
                            'before' => new Assert\Optional([new Iso8601()]),
                        ],
                        allowExtraFields: false,
                    )],
                ),
                'order[:property]' => new QueryParameter(
                    filter: new SortFilter(),
                    properties: ['createdAt', 'total'],
                    description: 'Sorts by createdAt or total, asc or desc. The default is createdAt desc.',
                    constraints: [new Assert\Choice(choices: ['asc', 'desc', 'ASC', 'DESC'], message: 'Use asc or desc.')],
                ),
            ],
        ),
        new Get(),
        new Get(
            uriTemplate: '/orders/{id}/receipt',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            normalizationContext: ['groups' => ['receipt:read'], 'skip_null_values' => false],
            output: Receipt::class,
            provider: ReceiptProvider::class,
        ),
        new Post(
            uriTemplate: '/checkout',
            input: CheckoutInput::class,
            read: false,
            processor: CheckoutProcessor::class,
            defaults: [IdempotencyKeyRequirement::ROUTE_DEFAULT => true],
        ),
        new Post(
            uriTemplate: '/orders/{id}/payments/prepare',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            status: 200,
            normalizationContext: ['groups' => ['prepared_payment:read'], 'preserve_empty_objects' => true],
            input: PreparePaymentInput::class,
            output: PreparedPayment::class,
            read: true,
            throwOnNotFound: true,
            processor: PreparePaymentProcessor::class,
        ),
        new Post(
            uriTemplate: '/orders/{id}/payments',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            normalizationContext: ['groups' => ['payment_outcome:read'], 'skip_null_values' => false, 'preserve_empty_objects' => true],
            input: StartPaymentInput::class,
            output: PaymentOutcome::class,
            read: true,
            throwOnNotFound: true,
            processor: StartPaymentProcessor::class,
            defaults: [IdempotencyKeyRequirement::ROUTE_DEFAULT => true],
        ),
        new Post(
            uriTemplate: '/orders/{id}/refund',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: RefundInput::class,
            read: true,
            throwOnNotFound: true,
            processor: RefundOrderProcessor::class,
        ),
        new Post(
            uriTemplate: '/orders/{id}/mark-paid',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            read: true,
            throwOnNotFound: true,
            processor: MarkOrderPaidProcessor::class,
        ),
        new Post(
            uriTemplate: '/orders/{id}/confirmation-email',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            status: 200,
            normalizationContext: ['groups' => ['email_sent:read']],
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            output: EmailSent::class,
            read: true,
            throwOnNotFound: true,
            processor: ResendOrderConfirmationProcessor::class,
        ),
        new Post(
            uriTemplate: '/orders/{id}/downloads/regrant',
            uriVariables: ['id' => new Link(fromClass: Order::class)],
            status: 200,
            normalizationContext: ['groups' => ['downloads_granted:read']],
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            output: DownloadsGranted::class,
            read: true,
            throwOnNotFound: true,
            processor: RegrantDownloadsProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['order:read']],
)]
class Order
{
    use IdTrait;

    public const int NOTES_MAX_LENGTH = 2000;

    private const array STATES = ['awaiting_payment', 'paid', 'cancelled', 'refunded'];

    #[ORM\Column(length: 32, unique: true)]
    #[Groups(['order:read'])]
    private string $number;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Customer $customer;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $email;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Basket $basket;

    #[ORM\Column(length: 32, enumType: OrderState::class)]
    #[Groups(['order:read'])]
    private OrderState $state = OrderState::AwaitingPayment;

    #[ORM\Column(length: 3)]
    #[Groups(['order:read'])]
    private string $currency;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $subtotal = 0;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $discount = 0;

    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['order:read'])]
    private int $postage = 0;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $total = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Coupon $coupon = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $couponCode = null;

    #[ORM\Embedded(class: BillingAddress::class)]
    #[Groups(['order:read'])]
    private BillingAddress $billingAddress;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['order:read'])]
    private ?string $notes = null;

    /**
     * @var Collection<int, OrderLine>
     */
    #[ORM\OneToMany(targetEntity: OrderLine::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['order:read'])]
    private Collection $lines;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'order')]
    #[ORM\OrderBy(['requestedAt' => 'ASC'])]
    #[Groups(['order:read'])]
    private Collection $payments;

    /**
     * @var Collection<int, OrderRefund>
     */
    #[ORM\OneToMany(targetEntity: OrderRefund::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy(['number' => 'ASC'])]
    #[Groups(['order:read'])]
    private Collection $refunds;

    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['order:read'])]
    private int $refundedTotal = 0;

    #[ORM\Column]
    private bool $basketChanged = false;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $paidAt = null;

    /**
     * The seller and VAT details the receipt was issued with, so later settings never rewrite it.
     *
     * @var ?array{sellerName: ?string, sellerAddress: list<string>, vatNumber: ?string, vatWording: ?string, vatRate: float|int}
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $receiptDetails = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $immediateAccessConsentAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['order:read'])]
    private ?\DateTimeImmutable $termsAcceptedAt = null;

    #[ORM\Column(length: 16, enumType: ReviewRequestState::class, options: ['default' => 'pending'])]
    private ReviewRequestState $reviewRequestState = ReviewRequestState::Pending;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewRequestedAt = null;

    public function __construct(string $number, Customer $customer, ?Basket $basket, string $currency, BillingAddress $billingAddress, \DateTimeImmutable $createdAt)
    {
        $this->number = $number;
        $this->customer = $customer;
        $this->email = $customer->getEmailAddress();
        $this->basket = $basket;
        $this->currency = $currency;
        $this->billingAddress = clone $billingAddress;
        $this->createdAt = $createdAt;
        $this->lines = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->refunds = new ArrayCollection();
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public static function fromSnapshot(OrderSnapshot $snapshot): self
    {
        $order = new self($snapshot->number, $snapshot->customer, null, $snapshot->currency, $snapshot->billingAddress, $snapshot->createdAt);
        if (null !== $snapshot->email) {
            $order->email = mb_substr($snapshot->email, 0, 255);
        }
        foreach ($snapshot->lines as $position => $line) {
            $order->addLine(OrderLine::fromSnapshot($order, $position, $line));
        }
        $order->postage = $snapshot->postage;
        $order->total += $snapshot->postage;
        $order->coupon = $snapshot->coupon;
        $couponCode = $snapshot->couponCode ?? $snapshot->coupon?->getCode();
        $order->couponCode = null === $couponCode ? null : mb_substr(Coupon::normaliseCode($couponCode), 0, 64);
        $order->state = $snapshot->state;
        $order->paidAt = $snapshot->paidAt;
        if (null !== $snapshot->refundedAt) {
            $order->recordImportedRefund($snapshot->refundedAt);
        }
        $order->reviewRequestState = $snapshot->reviewRequest;
        if (null !== $snapshot->payment) {
            Payment::fromSnapshot($order, $snapshot->payment);
        }

        return $order;
    }

    /**
     * @internal OrderImporter is the only caller
     */
    public function recordImportedRefund(\DateTimeImmutable $refundedAt): void
    {
        $this->state = OrderState::Refunded;
        $this->refundedAt = $refundedAt;
        $this->addRefund(new OrderRefund($this, null, $refundedAt));
    }

    /**
     * @return Collection<int, OrderRefund>
     */
    public function getRefunds(): Collection
    {
        return $this->refunds;
    }

    public function getRefundedTotal(): int
    {
        return $this->refundedTotal;
    }

    public function addRefund(OrderRefund $refund): void
    {
        $this->refunds->add($refund);
        $this->refundedTotal += $refund->getAmount();
    }

    public function getReviewRequestState(): ReviewRequestState
    {
        return $this->reviewRequestState;
    }

    public function getReviewRequestedAt(): ?\DateTimeImmutable
    {
        return $this->reviewRequestedAt;
    }

    /**
     * @param ?\DateTimeImmutable $at null when the request was sent somewhere else at an unknown time, such as by an old shop
     */
    public function markReviewRequested(?\DateTimeImmutable $at): void
    {
        $this->reviewRequestState = ReviewRequestState::Sent;
        $this->reviewRequestedAt = $at;
    }

    public function skipReviewRequest(): void
    {
        if (ReviewRequestState::Pending === $this->reviewRequestState) {
            $this->reviewRequestState = ReviewRequestState::Skipped;
        }
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function belongsTo(?object $user): bool
    {
        return true === $this->customer?->isUser($user);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getBasket(): ?Basket
    {
        return $this->basket;
    }

    public function getState(): OrderState
    {
        return $this->state;
    }

    /**
     * @internal the order's workflow is the only caller
     */
    public function setState(OrderState $state, array $context = []): void
    {
        $this->state = $state;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getSubtotal(): int
    {
        return $this->subtotal;
    }

    public function getDiscount(): int
    {
        return $this->discount;
    }

    public function getPostage(): int
    {
        return $this->postage;
    }

    #[Groups(['order:read'])]
    public function getRefundedPostage(): int
    {
        $refunded = 0;
        foreach ($this->refunds as $refund) {
            $refunded += $refund->getPostage();
        }

        return $refunded;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getCoupon(): ?Coupon
    {
        return $this->coupon;
    }

    public function getCouponCode(): ?string
    {
        return $this->couponCode;
    }

    public function useCoupon(Coupon $coupon): void
    {
        $this->coupon = $coupon;
        $this->couponCode = $coupon->getCode();
    }

    public function getBillingAddress(): BillingAddress
    {
        return clone $this->billingAddress;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $notes = null === $notes ? '' : trim($notes);
        $this->notes = '' === $notes ? null : $notes;
    }

    /**
     * @return Collection<int, OrderLine>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(OrderLine $line): void
    {
        $this->lines->add($line);
        $this->subtotal += $line->getSubtotal();
        $this->discount += $line->getDiscount();
        $this->total += $line->getTotal();
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function addPayment(Payment $payment): void
    {
        $this->payments->add($payment);
    }

    public function isPaidBy(Payment $payment): bool
    {
        return $payment->getOrder() === $this
            && PaymentStatus::Succeeded === $payment->getStatus()
            && $payment->getAmount() === $this->total
            && $payment->getCurrency() === $this->currency;
    }

    public function hasDownloads(): bool
    {
        foreach ($this->lines as $line) {
            if (null !== $line->getVariant()?->getFilePath()) {
                return true;
            }
            foreach ($line->getAllocations() as $allocation) {
                if (null !== $allocation->getVariant()?->getFilePath()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getImmediateAccessConsentAt(): ?\DateTimeImmutable
    {
        return $this->immediateAccessConsentAt;
    }

    public function recordImmediateAccessConsent(\DateTimeImmutable $at): void
    {
        $this->immediateAccessConsentAt ??= $at;
    }

    public function getTermsAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->termsAcceptedAt;
    }

    public function recordTermsAcceptance(\DateTimeImmutable $at): void
    {
        $this->termsAcceptedAt ??= $at;
    }

    public function isBasketChanged(): bool
    {
        return $this->basketChanged;
    }

    public function markBasketChanged(): void
    {
        $this->basketChanged = true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function markPaidAt(\DateTimeImmutable $paidAt): void
    {
        $this->paidAt = $paidAt;
    }

    /**
     * @return ?array{sellerName: ?string, sellerAddress: list<string>, vatNumber: ?string, vatWording: ?string, vatRate: float|int}
     */
    public function getReceiptDetails(): ?array
    {
        return $this->receiptDetails;
    }

    /**
     * @param array{sellerName: ?string, sellerAddress: list<string>, vatNumber: ?string, vatWording: ?string, vatRate: float|int} $details
     */
    public function recordReceiptDetails(array $details): void
    {
        $this->receiptDetails ??= $details;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function markCancelledAt(\DateTimeImmutable $cancelledAt): void
    {
        $this->cancelledAt = $cancelledAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function markRefundedAt(\DateTimeImmutable $refundedAt): void
    {
        $this->refundedAt = $refundedAt;
    }
}
