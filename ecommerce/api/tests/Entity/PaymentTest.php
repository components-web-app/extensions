<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Entity;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Tests\Payment\PaymentFixtures;

class PaymentTest extends TestCase
{
    public function testAPaymentForAMethodKeepsItsGatewayKindCodeAndName(): void
    {
        $method = PaymentFixtures::method('bank', 'offline', PaymentMethodKind::Offline, 'Bank transfer');
        $method->setInstructions('Pay to 12345678.');

        $payment = PaymentFixtures::payment($method);

        self::assertSame(['offline', PaymentMethodKind::Offline, 'bank', 'Bank transfer', 'Bank transfer', $method, 'Pay to 12345678.', 1299, 'EUR'], [$payment->getGateway(), $payment->getKind(), $payment->getMethodCode(), $payment->getMethodName(), $payment->getLabel(), $payment->getPaymentMethod(), $payment->getInstructions(), $payment->getAmount(), $payment->getCurrency()]);
    }

    public function testTheLabelIsTheGatewaysElseTheCardElseTheMethodName(): void
    {
        $labels = [];
        foreach ([['Visa', '4242', null], ['Visa', null, null], [null, null, null], ['Visa', '4242', 'Apple Pay (Visa)'], ['Visa', '42a2', null]] as [$type, $digits, $label]) {
            $payment = PaymentFixtures::payment();
            $payment->identify($type, $digits, $label);
            $labels[] = [$payment->getLabel(), $payment->getCardType(), $payment->getLastFourDigits()];
        }

        self::assertSame([
            ['Visa ending 4242', 'Visa', '4242'],
            ['Visa', 'Visa', null],
            ['Card', null, null],
            ['Apple Pay (Visa)', 'Visa', '4242'],
            ['Visa', 'Visa', null],
        ], $labels);
    }

    public function testALaterAnswerWithoutCardDetailsKeepsTheOnesGivenEarlier(): void
    {
        $payment = PaymentFixtures::payment();
        $payment->identify('Mastercard', '5100');

        $payment->identify(null, null);

        self::assertSame(['Mastercard ending 5100', 'Mastercard', '5100'], [$payment->getLabel(), $payment->getCardType(), $payment->getLastFourDigits()]);
    }

    public function testLongNamesAndLabelsAreCutToTheirColumns(): void
    {
        $payment = PaymentFixtures::payment(PaymentFixtures::method(name: str_repeat('n', 300)));
        $payment->identify(str_repeat('t', 40), null, str_repeat('l', 300));

        self::assertSame([255, 32, 255], [mb_strlen((string) $payment->getMethodName()), mb_strlen((string) $payment->getCardType()), mb_strlen((string) $payment->getLabel())]);
    }
}
