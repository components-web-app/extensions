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
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The firewall's user may have been loaded by another entity manager or rebuilt from a token, so baskets and orders are
 * given this entity manager's copy of it.
 */
final readonly class CurrentCustomer
{
    public function __construct(
        private Security $security,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function get(): ?CustomerInterface
    {
        return $this->managed($this->security->getUser());
    }

    public function managed(mixed $user): ?CustomerInterface
    {
        if (!$user instanceof CustomerInterface) {
            return null;
        }
        if ($this->entityManager->contains($user)) {
            return $user;
        }
        $metadata = $this->entityManager->getClassMetadata($user::class);
        $identifier = $metadata->getIdentifierValues($user);
        if ([] === $identifier) {
            return null;
        }
        $customer = $this->entityManager->find($metadata->getName(), $identifier);

        return $customer instanceof CustomerInterface ? $customer : null;
    }
}
