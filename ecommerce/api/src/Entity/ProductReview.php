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

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\FreeTextQueryFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;
use Cwa\ApiBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Doctrine\ReviewProductFilter;
use Silverback\EcommerceBundle\Model\ReviewStatus;
use Silverback\EcommerceBundle\State\ModerateReviewProcessor;
use Silverback\EcommerceBundle\State\ReviewPostProcessor;
use Silverback\EcommerceBundle\State\ReviewPostProvider;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_product_review')]
#[ORM\Index(fields: ['product', 'status', 'createdAt'])]
#[ORM\Index(fields: ['status', 'createdAt'])]
#[ORM\UniqueConstraint(columns: ['product_id', 'author_id'])]
#[UniqueEntity(fields: ['product', 'author'], message: 'You have already reviewed this product.', errorPath: 'product', ignoreNull: true)]
#[ApiResource(
    operations: [
        new GetCollection(
            order: ['createdAt' => 'DESC', 'id' => 'ASC'],
            paginationItemsPerPage: 10,
            parameters: [
                'product' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new ReviewProductFilter(),
                    description: 'Keeps the reviews of this product, given as its IRI or its id.',
                    constraints: [new Assert\Type('string')],
                ),
                'status' => new QueryParameter(
                    schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::STATUSES]],
                    filter: new ExactFilter(),
                    property: 'status',
                    description: 'Keeps the reviews in any of these statuses. Visitors and customers only ever see accepted reviews.',
                    constraints: [new Assert\All([new Assert\Choice(choices: self::STATUSES, message: 'Use new, accepted or rejected.')])],
                    castToArray: true,
                ),
                'search' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new FreeTextQueryFilter(new OrFilter(new PartialSearchFilter())),
                    properties: ['title', 'comment', 'authorName'],
                    description: 'Matches part of the title, comment or author name, whatever the case.',
                    constraints: [new Assert\Type('string')],
                ),
                'order[:property]' => new QueryParameter(
                    filter: new SortFilter(),
                    properties: ['createdAt', 'rating'],
                    description: 'Sorts by createdAt or rating, asc or desc. The default is createdAt desc.',
                    constraints: [new Assert\Choice(choices: ['asc', 'desc', 'ASC', 'DESC'], message: 'Use asc or desc.')],
                ),
            ],
        ),
        new Get(),
        new Post(
            security: "is_granted('ROLE_USER')",
            read: true,
            denormalizationContext: ['groups' => ['product_review:write', 'product_review:create'], 'denormalize_throw_on_relation_not_found' => false],
            provider: ReviewPostProvider::class,
            processor: ReviewPostProcessor::class,
        ),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
        new Post(
            uriTemplate: '/product_reviews/{id}/accept',
            uriVariables: ['id' => new Link(fromClass: ProductReview::class)],
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            read: true,
            throwOnNotFound: true,
            processor: ModerateReviewProcessor::class,
            extraProperties: [ModerateReviewProcessor::STATUS => ReviewStatus::Accepted],
        ),
        new Post(
            uriTemplate: '/product_reviews/{id}/reject',
            uriVariables: ['id' => new Link(fromClass: ProductReview::class)],
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            read: true,
            throwOnNotFound: true,
            processor: ModerateReviewProcessor::class,
            extraProperties: [ModerateReviewProcessor::STATUS => ReviewStatus::Rejected],
        ),
    ],
    normalizationContext: ['groups' => ['product_review:read']],
    denormalizationContext: ['groups' => ['product_review:write']],
)]
class ProductReview
{
    use IdTrait;

    private const array STATUSES = ['new', 'accepted', 'rejected'];

    #[ORM\ManyToOne(targetEntity: AbstractProduct::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\Expression('value !== null and value.isActive()', message: 'This product cannot be reviewed.')]
    #[ApiProperty(readableLink: false, writableLink: false)]
    #[Groups(['product_review:read', 'product_review:create'])]
    private ?AbstractProduct $product;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Customer $author;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(notInRangeMessage: 'Choose a rating from 1 to 5 stars.', min: 1, max: 5)]
    #[Groups(['product_review:read', 'product_review:write'])]
    private int $rating;

    #[ORM\Column]
    #[Assert\NotBlank(message: 'Give your review a title.')]
    #[Assert\Length(max: 255, maxMessage: 'The title can have up to 255 characters.')]
    #[Groups(['product_review:read', 'product_review:write'])]
    private string $title = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Write your review.')]
    #[Assert\Length(max: 5000, maxMessage: 'The review can have up to 5000 characters.')]
    #[Groups(['product_review:read', 'product_review:write'])]
    private string $comment = '';

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank(message: 'Give the name to show with your review.')]
    #[Assert\Length(max: 64, maxMessage: 'The name can have up to 64 characters.')]
    #[Groups(['product_review:read', 'product_review:write'])]
    private string $authorName = '';

    #[ORM\Column(length: 16, enumType: ReviewStatus::class)]
    #[Groups(['product_review:read'])]
    private ReviewStatus $status = ReviewStatus::New;

    #[ORM\Column]
    #[Groups(['product_review:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(?AbstractProduct $product = null, ?Customer $author = null, int $rating = 0, string $title = '', string $comment = '', string $authorName = '', ?\DateTimeImmutable $createdAt = null)
    {
        $this->product = $product;
        $this->author = $author;
        $this->rating = $rating;
        $this->setTitle($title);
        $this->setComment($comment);
        $this->setAuthorName($authorName);
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getProduct(): ?AbstractProduct
    {
        return $this->product;
    }

    public function setProduct(?AbstractProduct $product): void
    {
        $this->product = $product;
    }

    public function getAuthor(): ?Customer
    {
        return $this->author;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function setRating(int $rating): void
    {
        $this->rating = $rating;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = trim($title);
    }

    public function getComment(): string
    {
        return $this->comment;
    }

    public function setComment(string $comment): void
    {
        $this->comment = trim($comment);
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    public function setAuthorName(string $authorName): void
    {
        $this->authorName = trim($authorName);
    }

    public function getStatus(): ReviewStatus
    {
        return $this->status;
    }

    public function isAccepted(): bool
    {
        return ReviewStatus::Accepted === $this->status;
    }

    public function setStatus(ReviewStatus $status): void
    {
        $this->status = $status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
