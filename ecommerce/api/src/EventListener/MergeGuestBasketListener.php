<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Basket\BasketToken;
use Silverback\EcommerceBundle\Checkout\BasketChangeHandler;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener]
final readonly class MergeGuestBasketListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BasketToken $token,
        private BasketChangeHandler $changes,
        private CurrentCustomer $currentCustomer,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        $tokenHash = $this->token->hashFromRequest($request);
        $customer = null === $tokenHash ? null : $this->currentCustomer->managed($event->getUser());
        if (!$customer instanceof CustomerInterface) {
            return;
        }

        $this->token->forget($request);
        $repository = $this->entityManager->getRepository(Basket::class);
        $guestBasket = $repository->findOneBy(['tokenHash' => $tokenHash, 'customer' => null]);
        if (null === $guestBasket) {
            return;
        }

        $customerBasket = $repository->findOneBy(['customer' => $customer]);
        if (null === $customerBasket) {
            $guestBasket->assignTo($customer);
            $this->entityManager->flush();

            return;
        }
        $changed = !$guestBasket->getLines()->isEmpty() || null !== $guestBasket->getCoupon();
        $customerBasket->absorb($guestBasket);
        $this->entityManager->remove($guestBasket);
        $this->entityManager->flush();
        if ($changed) {
            $this->changes->basketChanged($customerBasket);
        }
    }
}
