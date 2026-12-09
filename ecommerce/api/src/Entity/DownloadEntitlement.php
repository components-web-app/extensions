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

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\Model\DownloadLink;
use Silverback\EcommerceBundle\State\DownloadLinkProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * A customer's right to download one variant's file, granted when an order is paid and revoked when it is refunded.
 * The file is read from the variant when it is downloaded, so a corrected file reaches everyone who bought it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_download_entitlement')]
#[ORM\UniqueConstraint(fields: ['order', 'variant'])]
#[ORM\Index(fields: ['customer', 'revokedAt'])]
#[ApiResource(
    shortName: 'Download',
    operations: [
        new GetCollection(
            uriTemplate: '/downloads',
            order: ['grantedAt' => 'DESC', 'title' => 'ASC', 'sku' => 'ASC'],
            security: "is_granted('IS_AUTHENTICATED')",
            parameters: [
                'order' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new IriFilter(),
                    property: 'order',
                    description: 'Keeps the downloads of the order with this IRI.',
                ),
            ],
        ),
        new GetCollection(
            uriTemplate: '/orders/{orderId}/downloads',
            uriVariables: ['orderId' => new Link(toProperty: 'order', fromClass: Order::class)],
            order: ['sku' => 'ASC'],
            normalizationContext: ['groups' => ['download:read', 'download:admin'], 'skip_null_values' => false],
            security: "is_granted('ROLE_ADMIN')",
            name: self::ORDER_DOWNLOADS,
        ),
        new Get(
            uriTemplate: '/downloads/{id}',
            security: "is_granted('IS_AUTHENTICATED')",
        ),
        new Post(
            uriTemplate: '/downloads/{id}/link',
            uriVariables: ['id' => new Link(fromClass: DownloadEntitlement::class)],
            status: 200,
            normalizationContext: ['groups' => ['download_link:read']],
            security: "is_granted('IS_AUTHENTICATED')",
            input: false,
            output: DownloadLink::class,
            read: true,
            throwOnNotFound: true,
            processor: DownloadLinkProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['download:read']],
    paginationItemsPerPage: 100,
)]
class DownloadEntitlement
{
    use IdTrait;

    public const string ORDER_DOWNLOADS = 'ecommerce_order_downloads';

    #[ORM\ManyToOne(targetEntity: CustomerInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CustomerInterface $customer;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['download:read'])]
    private Order $order;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ProductVariant $variant;

    #[ORM\Column]
    #[Groups(['download:read'])]
    private string $sku;

    #[ORM\Column]
    #[Groups(['download:read'])]
    private string $title;

    #[ORM\Column]
    #[Groups(['download:read'])]
    private string $format;

    #[ORM\Column]
    #[Groups(['download:read'])]
    private \DateTimeImmutable $grantedAt;

    #[ORM\Column(nullable: true)]
    #[Groups(['download:admin'])]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column]
    #[Groups(['download:read'])]
    private int $downloadCount = 0;

    #[ORM\Column(nullable: true)]
    #[Groups(['download:read'])]
    private ?\DateTimeImmutable $lastDownloadedAt = null;

    public function __construct(Order $order, CustomerInterface $customer, ProductVariant $variant, string $sku, string $title, string $format, \DateTimeImmutable $grantedAt)
    {
        $this->order = $order;
        $this->customer = $customer;
        $this->variant = $variant;
        $this->sku = $sku;
        $this->title = $title;
        $this->format = $format;
        $this->grantedAt = $grantedAt;
    }

    public function getCustomer(): CustomerInterface
    {
        return $this->customer;
    }

    public function belongsTo(?object $user): bool
    {
        $id = $user instanceof CustomerInterface ? $user->getId() : null;

        return null !== $id && true === $this->customer->getId()?->equals($id);
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    #[Groups(['download:read'])]
    public function getOrderNumber(): string
    {
        return $this->order->getNumber();
    }

    public function getVariant(): ?ProductVariant
    {
        return $this->variant;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getGrantedAt(): \DateTimeImmutable
    {
        return $this->grantedAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function isRevoked(): bool
    {
        return null !== $this->revokedAt;
    }

    public function getDownloadCount(): int
    {
        return $this->downloadCount;
    }

    public function getLastDownloadedAt(): ?\DateTimeImmutable
    {
        return $this->lastDownloadedAt;
    }
}
