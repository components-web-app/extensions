<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Acts as a second checkout that creates the order number sequence, numbering its own order 1, between this request
 * finding no sequence and saving one.
 */
final class OrderSequenceRace implements Middleware
{
    private const string TABLE = 'ecommerce_order_sequence';

    private static string $stage = 'off';

    public static function arm(): void
    {
        self::$stage = 'armed';
    }

    public static function reset(): void
    {
        self::$stage = 'off';
    }

    public static function happened(): bool
    {
        return 'done' === self::$stage;
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                return new class(parent::connect($params)) extends AbstractConnectionMiddleware {
                    public function prepare(string $sql): Statement
                    {
                        OrderSequenceRace::saw($sql);

                        return parent::prepare($sql);
                    }

                    public function query(string $sql): Result
                    {
                        OrderSequenceRace::saw($sql);

                        return parent::query($sql);
                    }

                    public function exec(string $sql): int|string
                    {
                        if (OrderSequenceRace::shouldInsertBefore($sql)) {
                            parent::exec("INSERT INTO ecommerce_order_sequence (name, last) VALUES ('order', 1)");
                        }

                        return parent::exec($sql);
                    }
                };
            }
        };
    }

    /**
     * @internal
     */
    public static function saw(string $sql): void
    {
        if ('armed' === self::$stage && str_starts_with(ltrim($sql), 'SELECT') && str_contains($sql, self::TABLE)) {
            self::$stage = 'selected';
        }
    }

    /**
     * @internal
     */
    public static function shouldInsertBefore(string $sql): bool
    {
        if ('selected' !== self::$stage || !str_starts_with(ltrim($sql), 'SAVEPOINT')) {
            return false;
        }
        self::$stage = 'done';

        return true;
    }
}
