<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Checkout\CheckoutAgreements;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\PaymentOutcome;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Model\StartPaymentInput;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayAction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\PaymentManager;
use Silverback\EcommerceBundle\Payment\PaymentMethods;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<StartPaymentInput, PaymentOutcome>
 */
final readonly class StartPaymentProcessor implements ProcessorInterface
{
    public const string TERMS_NOT_ACCEPTED = 'Agree to the terms and conditions before paying.';
    public const string NO_IMMEDIATE_ACCESS_CONSENT = 'Agree to get your downloads straight away, which ends your right to cancel, before paying.';
    private const array TOP_LEVEL_FIELDS = ['browser'];

    public function __construct(
        private Security $security,
        private PaymentManager $payments,
        private ClockInterface $clock,
        private EntityManagerInterface $entityManager,
        private CheckoutAgreements $agreements,
        private PaymentMethods $methods,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PaymentOutcome
    {
        \assert($data instanceof StartPaymentInput);
        $order = $context['read_data'] ?? null;
        if (!$order instanceof Order || !$order->belongsTo($this->security->getUser())) {
            throw new NotFoundHttpException('Not Found');
        }
        $paymentMethod = $this->methods->enabled($data->method);
        if (null === $paymentMethod) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation(PaymentManager::METHOD_UNAVAILABLE, PaymentManager::METHOD_UNAVAILABLE, [], $data, 'method', $data->method)]));
        }
        $request = $context['request'] ?? null;
        if (null !== $data->browser && $request instanceof Request) {
            $data->browser->ip = (string) $request->getClientIp();
            $data->browser->acceptHeader = (string) $request->headers->get('Accept', '*/*');
        }

        $termsRequired = $this->agreements->termsAcceptanceRequired($order);
        $consentRequired = $this->agreements->immediateAccessConsentRequired($order);
        $violations = new ConstraintViolationList();
        if ($termsRequired && !$data->termsAccepted) {
            $violations->add(new ConstraintViolation(self::TERMS_NOT_ACCEPTED, self::TERMS_NOT_ACCEPTED, [], $data, 'termsAccepted', false));
        }
        if ($consentRequired && !$data->immediateAccessConsent) {
            $violations->add(new ConstraintViolation(self::NO_IMMEDIATE_ACCESS_CONSENT, self::NO_IMMEDIATE_ACCESS_CONSENT, [], $data, 'immediateAccessConsent', false));
        }
        if (\count($violations) > 0) {
            throw new ValidationException($violations);
        }
        $agreedAt = $this->clock->now();

        [$payment, $result] = $this->payments->start($order, $paymentMethod, $data->payload, $data->browser, $request instanceof Request ? $request->getClientIp() : null);
        if ($termsRequired) {
            $order->recordTermsAcceptance($agreedAt);
        }
        if ($consentRequired) {
            $order->recordImmediateAccessConsent($agreedAt);
        }
        if ($termsRequired || $consentRequired) {
            $this->entityManager->flush();
        }

        if (GatewayOutcome::Declined === $result->outcome && [] !== $result->fieldErrors) {
            $violations = new ConstraintViolationList();
            foreach ($result->fieldErrors as $error) {
                $path = \in_array($error['property'], self::TOP_LEVEL_FIELDS, true) ? $error['property'] : 'payload.' . $error['property'];
                $violations->add(new ConstraintViolation($error['message'], $error['message'], [], null, $path, null));
            }
            throw new ValidationException($violations);
        }
        if (GatewayOutcome::Pending === $result->outcome && PaymentStatus::Pending === $payment->getStatus()) {
            throw new HttpException(502, 'The payment could not be confirmed. Check the order before trying again.');
        }

        $inProgress = \in_array($payment->getStatus(), [PaymentStatus::Challenge, PaymentStatus::Pending], true);

        return new PaymentOutcome(
            $payment->getVendorTxCode(),
            $payment->getStatus()->value,
            PaymentStatus::Failed === $payment->getStatus() ? $payment->getStatusDetail() : null,
            $inProgress && null !== $result->action ? self::action($result->action) : null,
        );
    }

    /**
     * @return \ArrayObject<string, mixed>
     */
    private static function action(GatewayAction $action): \ArrayObject
    {
        return new \ArrayObject(['type' => $action->type->value, 'url' => $action->url, 'fields' => new \ArrayObject($action->fields), 'data' => new \ArrayObject($action->data)]);
    }
}
