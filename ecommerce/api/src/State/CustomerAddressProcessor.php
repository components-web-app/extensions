<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Entity\CustomerAddress;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Keeps one default address per customer: the first one saved, the one chosen, or after the default is deleted, the
 * oldest left.
 *
 * @implements ProcessorInterface<CustomerAddress, CustomerAddress|null>
 */
final readonly class CustomerAddressProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CurrentCustomer $currentCustomer,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?CustomerAddress
    {
        \assert($data instanceof CustomerAddress);

        return $this->entityManager->wrapInTransaction(function () use ($data, $operation): ?CustomerAddress {
            if ($operation instanceof DeleteOperationInterface) {
                $this->delete($data);

                return null;
            }
            if (CustomerAddress::MAKE_DEFAULT === $operation->getName()) {
                $this->makeDefault($data);

                return $data;
            }
            $customer = $this->currentCustomer->get() ?? throw new AccessDeniedException();
            $data->setCustomer($customer);
            $data->setCreatedAt($this->clock->now());
            $data->setDefault([] === $this->addressesOf($customer));
            $this->entityManager->persist($data);
            $this->entityManager->flush();

            return $data;
        });
    }

    private function makeDefault(CustomerAddress $address): void
    {
        foreach ($this->addressesOf($address->getCustomer()) as $other) {
            $other->setDefault($other === $address);
        }
        $this->entityManager->flush();
    }

    private function delete(CustomerAddress $address): void
    {
        $customer = $address->getCustomer();
        $wasDefault = $address->isDefault();
        $this->entityManager->remove($address);
        $this->entityManager->flush();
        if ($wasDefault) {
            $next = $this->addressesOf($customer)[0] ?? null;
            $next?->setDefault(true);
            $this->entityManager->flush();
        }
    }

    /**
     * @return list<CustomerAddress>
     */
    private function addressesOf(?CustomerInterface $customer): array
    {
        if (null === $customer) {
            return [];
        }

        return array_values($this->entityManager->getRepository(CustomerAddress::class)->findBy(['customer' => $customer], ['createdAt' => 'ASC', 'id' => 'ASC']));
    }
}
