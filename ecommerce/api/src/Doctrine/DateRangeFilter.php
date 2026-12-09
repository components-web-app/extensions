<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;

/**
 * `?property[after]=...&property[before]=...`, both inclusive. Each bound is an ISO 8601 date or date and time, and is
 * compared as wall-clock time in PHP's default timezone, which is how Doctrine stores the column.
 */
final readonly class DateRangeFilter implements FilterInterface
{
    private const array OPERATORS = ['after' => '>=', 'before' => '<='];

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        $value = $parameter instanceof Parameter ? $parameter->getValue() : null;
        if (!$parameter instanceof Parameter || !\is_array($value)) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $property = $parameter->getProperty() ?? $parameter->getKey();
        $timezone = new \DateTimeZone(date_default_timezone_get());
        foreach (self::OPERATORS as $bound => $operator) {
            if (!\is_string($value[$bound] ?? null)) {
                continue;
            }
            $name = $queryNameGenerator->generateParameterName($property . '_' . $bound);
            $queryBuilder
                ->andWhere(\sprintf('%s.%s %s :%s', $alias, $property, $operator, $name))
                ->setParameter($name, (new \DateTimeImmutable($value[$bound], $timezone))->setTimezone($timezone), Types::DATETIME_IMMUTABLE);
        }
    }

    public function getDescription(string $resourceClass): array
    {
        return [];
    }
}
