<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

final readonly class GatewayResult
{
    public const string NOT_ACCEPTED = 'The payment details were not accepted.';

    /**
     * @param list<array{property: string, message: string}> $fieldErrors
     */
    private function __construct(
        public GatewayOutcome $outcome,
        public ?string $transactionId = null,
        public ?string $statusCode = null,
        public ?string $statusDetail = null,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $cardType = null,
        public ?string $lastFourDigits = null,
        public ?string $label = null,
        public ?GatewayAction $action = null,
        public array $fieldErrors = [],
        public ?string $adminMessage = null,
    ) {
    }

    /**
     * The provider's own answer, which only admins see.
     */
    public function withAdminMessage(?string $message): self
    {
        return new self($this->outcome, $this->transactionId, $this->statusCode, $this->statusDetail, $this->amount, $this->currency, $this->cardType, $this->lastFourDigits, $this->label, $this->action, $this->fieldErrors, $message);
    }

    public static function paid(?string $transactionId, ?int $amount, ?string $currency, ?string $statusCode = null, ?string $statusDetail = null, ?string $cardType = null, ?string $lastFourDigits = null, ?string $label = null): self
    {
        return new self(GatewayOutcome::Paid, $transactionId, $statusCode, $statusDetail, $amount, $currency, $cardType, $lastFourDigits, $label);
    }

    public static function declined(?string $transactionId, ?string $statusCode, ?string $statusDetail, ?string $cardType = null, ?string $lastFourDigits = null, ?string $label = null): self
    {
        return new self(GatewayOutcome::Declined, $transactionId, $statusCode, $statusDetail, cardType: $cardType, lastFourDigits: $lastFourDigits, label: $label);
    }

    /**
     * @param list<array{property: string, message: string}> $fieldErrors
     */
    public static function invalid(array $fieldErrors, string $statusDetail = self::NOT_ACCEPTED): self
    {
        return new self(GatewayOutcome::Declined, statusDetail: $statusDetail, fieldErrors: $fieldErrors);
    }

    public static function pending(?string $transactionId = null, ?string $statusCode = null, ?string $statusDetail = null): self
    {
        return new self(GatewayOutcome::Pending, $transactionId, $statusCode, $statusDetail);
    }

    public static function actionRequired(GatewayAction $action, ?string $transactionId, ?string $statusCode = null, ?string $statusDetail = null, ?string $cardType = null, ?string $label = null): self
    {
        return new self(GatewayOutcome::ActionRequired, $transactionId, $statusCode, $statusDetail, cardType: $cardType, label: $label, action: $action);
    }

    public static function awaitingCustomer(?string $transactionId, ?string $statusCode = null, ?string $statusDetail = null): self
    {
        return new self(GatewayOutcome::ActionRequired, $transactionId, $statusCode, $statusDetail);
    }

    public function isOutcomeUnknown(): bool
    {
        return GatewayOutcome::Pending === $this->outcome;
    }
}
