<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\User\AbstractUser;
use Silverback\EcommerceBundle\Model\NewsletterSubscriberInterface;

#[ORM\Entity]
#[ORM\Table(name: 'test_user')]
class User extends AbstractUser implements NewsletterSubscriberInterface
{
    #[ORM\Column(options: ['default' => false])]
    private bool $subscribedToNewsletter;

    /**
     * @param list<string> $roles
     */
    public function __construct(string $username = '', string $password = '', array $roles = ['ROLE_USER'], bool $subscribedToNewsletter = false, ?string $emailAddress = null)
    {
        parent::__construct($username, $emailAddress ?? $username . '@example.com', false, $roles, $password);
        $this->subscribedToNewsletter = $subscribedToNewsletter;
        $this->setCreatedAt(new \DateTimeImmutable());
        $this->setModifiedAt(new \DateTime());
    }

    public function isSubscribedToNewsletter(): bool
    {
        return $this->subscribedToNewsletter;
    }

    public function setSubscribedToNewsletter(bool $subscribedToNewsletter): void
    {
        $this->subscribedToNewsletter = $subscribedToNewsletter;
    }
}
