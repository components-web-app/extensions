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

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The fields, columns and rules of a postal address, shared by an order's billing address and a customer's saved ones.
 */
trait AddressFields
{
    private const array COUNTRIES_WITHOUT_POSTCODES = ['IE'];

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 100)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 100)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public string $lastName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 100)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public string $address1 = '';

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public ?string $address2 = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 80)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public string $city = '';

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public ?string $postalCode = null;

    #[ORM\Column(length: 2)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/\A[A-Z]{2}\z/', message: 'Use the two-letter country code, such as GB.')]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public string $country = '';

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Regex(pattern: '/\A[A-Z]{2}\z/', message: 'Use the two-letter state code.')]
    #[Groups(['order:read', 'customer_address:read', 'customer_address:write'])]
    public ?string $state = null;

    #[Assert\Callback]
    public function validatePostalCode(ExecutionContextInterface $context): void
    {
        if (!\in_array($this->country, self::COUNTRIES_WITHOUT_POSTCODES, true) && '' === trim((string) $this->postalCode)) {
            $context->buildViolation('This value should not be blank.')->atPath('postalCode')->addViolation();
        }
        if ('US' === $this->country && null === $this->state) {
            $context->buildViolation('A US address needs a state.')->atPath('state')->addViolation();
        }
    }
}
