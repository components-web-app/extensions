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

/**
 * Mapped for the schema only: the idempotency listener reads and writes the table through DBAL, so it works whatever
 * state the entity manager is in when a response is sent.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: IdempotencyRecord::TABLE)]
class IdempotencyRecord
{
    public const string TABLE = 'ecommerce_idempotency_record';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 64)]
    private string $id;

    #[ORM\Column(name: 'fingerprint', length: 64)]
    private string $fingerprint;

    #[ORM\Column(name: 'status_code', nullable: true)]
    private ?int $statusCode = null;

    #[ORM\Column(name: 'headers', type: 'json', nullable: true)]
    private ?array $headers = null;

    #[ORM\Column(name: 'body', type: 'text', nullable: true)]
    private ?string $body = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    private function __construct()
    {
    }
}
