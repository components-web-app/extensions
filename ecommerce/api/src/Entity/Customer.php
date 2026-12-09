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
use Silverback\ApiComponentsBundle\Entity\User\AbstractUser;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;

/**
 * The shop's side of a CWA user: what baskets, orders, addresses, downloads and reviews belong to. Created the first
 * time a signed-in user needs one, and never serialised. The user is the user_class setting's, through Doctrine
 * resolve_target_entities.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_customer')]
class Customer
{
    use IdTrait;

    #[ORM\OneToOne(targetEntity: AbstractUser::class)]
    #[ORM\JoinColumn(name: 'user_id', unique: true, nullable: false, onDelete: 'CASCADE')]
    private AbstractUser $user;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(AbstractUser $user, ?\DateTimeImmutable $createdAt = null)
    {
        $this->user = $user;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getUser(): AbstractUser
    {
        return $this->user;
    }

    public function isUser(?object $user): bool
    {
        if (!$user instanceof AbstractUser) {
            return false;
        }
        if ($user === $this->user) {
            return true;
        }
        $id = $user->getId();

        return null !== $id && true === $this->user->getId()?->equals($id);
    }

    public function getEmailAddress(): ?string
    {
        return $this->user->getEmailAddress();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
