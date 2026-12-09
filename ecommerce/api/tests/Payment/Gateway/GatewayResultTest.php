<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment\Gateway;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayAction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayActionType;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;

class GatewayResultTest extends TestCase
{
    public function testPaidCarriesWhatWasTakenAndHow(): void
    {
        $result = GatewayResult::paid('tx', 1299, 'GBP', '0000', 'Authorised', cardType: 'Visa', lastFourDigits: '4242', label: 'Visa ending 4242');

        self::assertSame([GatewayOutcome::Paid, 'tx', 1299, 'GBP', '0000', 'Authorised', 'Visa', '4242', 'Visa ending 4242', null, []], self::fields($result));
    }

    public function testDeclinedMayCarryFieldErrors(): void
    {
        $errors = [['property' => 'cardIdentifier', 'message' => 'Expired.']];

        self::assertSame([GatewayOutcome::Declined, 'tx', null, null, '2000', 'Declined', null, null, null, null, []], self::fields(GatewayResult::declined('tx', '2000', 'Declined')));
        self::assertSame([GatewayOutcome::Declined, null, null, null, null, 'The payment details were not accepted.', null, null, null, null, $errors], self::fields(GatewayResult::invalid($errors)));
    }

    public function testPendingMeansTheOutcomeIsUnknown(): void
    {
        $result = GatewayResult::pending('tx', '500', 'No answer');

        self::assertSame([GatewayOutcome::Pending, 'tx', null, null, '500', 'No answer', null, null, null, null, []], self::fields($result));
        self::assertTrue($result->isOutcomeUnknown());
        self::assertFalse(GatewayResult::awaitingCustomer('tx')->isOutcomeUnknown());
    }

    public function testAnActionIsRequiredWithOrWithoutOneToGiveTheCustomer(): void
    {
        $challenge = GatewayAction::challenge('https://acs.example.com', ['creq' => 'abc']);
        $result = GatewayResult::actionRequired($challenge, 'tx', '2021', 'Challenge', cardType: 'Visa');

        self::assertSame([GatewayOutcome::ActionRequired, 'tx', null, null, '2021', 'Challenge', 'Visa', null, null, $challenge, []], self::fields($result));
        self::assertSame([GatewayOutcome::ActionRequired, 'tx', null, null, null, null, null, null, null, null, []], self::fields(GatewayResult::awaitingCustomer('tx')));
    }

    public function testActions(): void
    {
        self::assertSame([GatewayActionType::Redirect, 'https://pay.example.com', [], []], self::action(GatewayAction::redirect('https://pay.example.com')));
        self::assertSame([GatewayActionType::Challenge, 'https://acs.example.com', ['creq' => 'abc'], []], self::action(GatewayAction::challenge('https://acs.example.com', ['creq' => 'abc'])));
        self::assertSame([GatewayActionType::Client, null, [], ['token' => 't']], self::action(GatewayAction::client(['token' => 't'])));
    }

    public function testARedirectOrChallengeNeedsASecureUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        GatewayAction::redirect('http://pay.example.com');
    }

    public function testAChallengeNeedsASecureUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        GatewayAction::challenge('javascript:alert(1)', []);
    }

    /**
     * @return list<mixed>
     */
    private static function fields(GatewayResult $result): array
    {
        return [$result->outcome, $result->transactionId, $result->amount, $result->currency, $result->statusCode, $result->statusDetail, $result->cardType, $result->lastFourDigits, $result->label, $result->action, $result->fieldErrors];
    }

    /**
     * @return list<mixed>
     */
    private static function action(GatewayAction $action): array
    {
        return [$action->type, $action->url, $action->fields, $action->data];
    }
}
