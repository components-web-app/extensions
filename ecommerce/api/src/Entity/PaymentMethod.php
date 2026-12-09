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

use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;
use Silverback\ApiComponentsBundle\Entity\Utility\IdTrait;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestResult;
use Silverback\EcommerceBundle\Serializer\AdminPaymentMethodContextBuilder;
use Silverback\EcommerceBundle\State\DeletePaymentMethodProcessor;
use Silverback\EcommerceBundle\State\PaymentMethodConfigProcessor;
use Silverback\EcommerceBundle\State\TestConnectionProcessor;
use Silverback\EcommerceBundle\Validator\ValidGatewayConfig;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'ecommerce_payment_method')]
#[UniqueEntity('code')]
#[ValidGatewayConfig]
#[ApiResource(
    operations: [
        new GetCollection(
            order: ['position' => 'ASC', 'code' => 'ASC'],
            parameters: [
                'search' => new QueryParameter(
                    schema: ['type' => 'string'],
                    filter: new PartialSearchFilter(),
                    property: 'name',
                    description: 'Matches part of the name, whatever the case.',
                    constraints: [new Assert\Type('string')],
                ),
                'order[:property]' => new QueryParameter(
                    filter: new SortFilter(),
                    properties: ['position', 'name'],
                    description: 'Sorts by position or name, asc or desc. The default is position, then code.',
                    constraints: [new Assert\Choice(choices: ['asc', 'desc', 'ASC', 'DESC'], message: 'Use asc or desc.')],
                ),
            ],
        ),
        new Get(),
        new Post(
            security: "is_granted('ROLE_ADMIN')",
            denormalizationContext: ['groups' => [self::WRITE, self::CREATE]],
            processor: PaymentMethodConfigProcessor::class,
        ),
        new Patch(security: "is_granted('ROLE_ADMIN')", processor: PaymentMethodConfigProcessor::class),
        new Delete(security: "is_granted('ROLE_ADMIN')", processor: DeletePaymentMethodProcessor::class),
        new Post(
            uriTemplate: '/payment_methods/{id}/test-connection',
            status: 200,
            normalizationContext: ['groups' => ['connection_test:read']],
            security: "is_granted('ROLE_ADMIN')",
            input: false,
            output: ConnectionTestResult::class,
            read: true,
            processor: TestConnectionProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => [self::READ]],
    denormalizationContext: ['groups' => [self::WRITE]],
)]
class PaymentMethod
{
    use IdTrait;

    public const string READ = 'payment_method:read';
    public const string WRITE = 'payment_method:write';
    public const string CREATE = 'payment_method:create';

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    #[Assert\Regex(pattern: '/\A[a-z0-9]+(?:[_-][a-z0-9]+)*\z/', message: 'Use lower-case letters and digits, joined by hyphens or underscores.')]
    #[Groups([self::READ, self::CREATE])]
    private string $code = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups([self::READ, self::WRITE])]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 2000)]
    #[Groups([self::READ, self::WRITE])]
    private ?string $description = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 5000)]
    #[Groups([AdminPaymentMethodContextBuilder::GROUP, self::WRITE])]
    private ?string $instructions = null;

    #[ORM\Column]
    #[Groups([AdminPaymentMethodContextBuilder::GROUP, self::WRITE])]
    private int $position = 0;

    #[ORM\Column]
    #[Groups([AdminPaymentMethodContextBuilder::GROUP, self::WRITE])]
    private bool $enabled = true;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    #[Groups([self::READ, self::WRITE])]
    private string $gatewayFactory = '';

    #[ORM\Column(length: 16, enumType: PaymentMethodKind::class)]
    #[Assert\NotNull]
    #[Groups([self::READ, self::WRITE])]
    private ?PaymentMethodKind $kind = null;

    /**
     * @var array<string, string|int|bool>
     */
    #[ORM\Column(type: 'json')]
    private array $storedConfig = [];

    /**
     * @var array<string, string>
     */
    #[ORM\Column(type: 'json')]
    private array $sealedSecrets = [];

    /**
     * @var array<string, mixed>|null
     */
    #[ApiProperty(readable: false, schema: ['type' => 'object'])]
    #[Groups([self::WRITE])]
    private ?array $gatewayConfig = null;

    private bool $factoryChanged = false;

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = $code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): void
    {
        $this->instructions = $instructions;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getGatewayFactory(): string
    {
        return $this->gatewayFactory;
    }

    public function setGatewayFactory(string $gatewayFactory): void
    {
        if ($gatewayFactory !== $this->gatewayFactory) {
            $this->factoryChanged = true;
        }
        $this->gatewayFactory = $gatewayFactory;
    }

    public function getKind(): ?PaymentMethodKind
    {
        return $this->kind;
    }

    public function setKind(PaymentMethodKind $kind): void
    {
        $this->kind = $kind;
    }

    /**
     * @param array<string, mixed> $gatewayConfig
     */
    public function setGatewayConfig(array $gatewayConfig): void
    {
        $this->gatewayConfig = $gatewayConfig;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingConfig(): ?array
    {
        return $this->gatewayConfig;
    }

    public function isFactoryChanged(): bool
    {
        return $this->factoryChanged;
    }

    /**
     * @return array<string, string|int|bool>
     */
    public function getStoredConfig(): array
    {
        return $this->storedConfig;
    }

    /**
     * @return array<string, string>
     */
    public function getSealedSecrets(): array
    {
        return $this->sealedSecrets;
    }

    /**
     * @param array<string, string|int|bool> $values
     * @param array<string, string>          $sealedSecrets
     */
    public function storeConfig(array $values, array $sealedSecrets): void
    {
        $this->storedConfig = $values;
        $this->sealedSecrets = $sealedSecrets;
        $this->gatewayConfig = null;
        $this->factoryChanged = false;
    }
}
