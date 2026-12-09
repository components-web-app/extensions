<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Customer;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\ApiComponentsBundle\Entity\User\AbstractUser;
use Silverback\EcommerceBundle\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Finds the customer of the signed-in user, or of any user of the user_class setting. get() and of() create one, to be
 * saved with the caller's next flush; find() never does. The firewall's user may have been loaded by another entity
 * manager or rebuilt from a token, so it is looked up by its id.
 */
final class CurrentCustomer implements ResetInterface
{
    /** @var array<string, Customer> */
    private array $created = [];

    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $userClass,
    ) {
    }

    public function get(): ?Customer
    {
        return $this->of($this->security->getUser());
    }

    public function find(): ?Customer
    {
        return $this->lookUp($this->security->getUser(), false);
    }

    public function of(mixed $user): ?Customer
    {
        return $this->lookUp($user, true);
    }

    public function reset(): void
    {
        $this->created = [];
    }

    private function lookUp(mixed $user, bool $create): ?Customer
    {
        if (!$user instanceof $this->userClass || !$user instanceof AbstractUser) {
            return null;
        }
        $id = $user->getId();
        if (null === $id) {
            return null;
        }
        $key = $id->toString();
        $created = $this->created[$key] ?? null;
        if (null !== $created && $this->entityManager->contains($created)) {
            return $created;
        }
        unset($this->created[$key]);

        $customer = $this->entityManager->getRepository(Customer::class)->findOneBy(['user' => $id]);
        if (null !== $customer || !$create) {
            return $customer;
        }
        $managed = $this->entityManager->contains($user) ? $user : $this->entityManager->find($this->userClass, $id);
        if (!$managed instanceof AbstractUser) {
            return null;
        }
        $customer = new Customer($managed);
        $this->entityManager->persist($customer);

        return $this->created[$key] = $customer;
    }
}
