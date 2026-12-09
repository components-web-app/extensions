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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\State\CustomerAddressProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_customer_address')]
#[ORM\Index(fields: ['customer', 'createdAt'])]
#[ApiResource(
    operations: [
        new GetCollection(order: ['default' => 'DESC', 'createdAt' => 'ASC', 'id' => 'ASC'], paginationEnabled: false),
        new Get(),
        new Post(processor: CustomerAddressProcessor::class),
        new Patch(),
        new Delete(processor: CustomerAddressProcessor::class),
        new Post(
            uriTemplate: '/customer_addresses/{id}/default',
            uriVariables: ['id' => new Link(fromClass: CustomerAddress::class)],
            status: 200,
            input: false,
            read: true,
            throwOnNotFound: true,
            processor: CustomerAddressProcessor::class,
            name: self::MAKE_DEFAULT,
        ),
    ],
    normalizationContext: ['groups' => ['customer_address:read']],
    denormalizationContext: ['groups' => ['customer_address:write']],
    security: "is_granted('IS_AUTHENTICATED')",
)]
class CustomerAddress
{
    use AddressFields;
    use IdTrait;

    public const string MAKE_DEFAULT = 'customer_address_make_default';

    #[ORM\ManyToOne(targetEntity: CustomerInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?CustomerInterface $customer = null;

    #[ORM\Column(name: 'is_default')]
    #[Groups(['customer_address:read'])]
    private bool $default = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getCustomer(): ?CustomerInterface
    {
        return $this->customer;
    }

    public function setCustomer(CustomerInterface $customer): void
    {
        $this->customer = $customer;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }

    public function setDefault(bool $default): void
    {
        $this->default = $default;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function toBillingAddress(): BillingAddress
    {
        $billing = new BillingAddress();
        foreach (['firstName', 'lastName', 'address1', 'address2', 'city', 'postalCode', 'country', 'state'] as $field) {
            $billing->{$field} = $this->{$field};
        }

        return $billing;
    }
}
