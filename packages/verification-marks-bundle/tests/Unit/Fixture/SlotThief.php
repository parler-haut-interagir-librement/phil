<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractResultMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use LogicException;
use Override;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use SensitiveParameter;

/**
 * Other requests that take places of a subject between the store's read of the free places and its insert: each armed
 * theft commits its standing mark when the store opens the transaction of an insert, one theft per transaction.
 *
 * The places come back as text, as pdo_mysql gives them. With `$stale`, the read of the free places does not see the
 * stolen marks, as a read of a snapshot taken before the thefts would not. `$transactions` counts the inserts tried.
 */
final class SlotThief implements Middleware
{
    public int $transactions = 0;

    /** @var list<string> */
    private array $thefts = [];

    public function __construct(
        public readonly bool $stale = false,
    ) {
    }

    public function arm(string $subject, int $slot): void
    {
        $this->thefts[] = \sprintf(
            "INSERT INTO phil_verification_marks (id, subject_type, subject_id, kind, claim, standing_key, standing_slot, issued_at, checked_at) VALUES ('stolen-%d', 'member', '%s', 'granted', 'Stolen', '%s', %d, '2026-06-01 10:00:00', '2026-06-01 10:00:00')",
            $slot,
            $subject,
            hash('sha256', 'stolen'.$slot),
            $slot,
        );
    }

    /**
     * Commits the next armed mark, if any, before the transaction begins. A store that never stops trying fails here.
     */
    public function steal(DriverConnection $connection): void
    {
        if (++$this->transactions > VerificationMarksTables::SLOTS + 1) {
            throw new LogicException('The store tried more inserts than there are places.');
        }

        $theft = array_shift($this->thefts);

        if (null !== $theft) {
            $connection->exec($theft);
        }
    }

    /**
     * The read of the free places as the thief lets the store see it.
     */
    public function read(string $sql): string
    {
        return $this->stale && str_starts_with($sql, 'SELECT standing_slot') ? $sql." AND id NOT LIKE 'stolen-%'" : $sql;
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly SlotThief $thief)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                return new class(parent::connect($params), $this->thief) extends AbstractConnectionMiddleware {
                    public function __construct(DriverConnection $connection, private readonly SlotThief $thief)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function beginTransaction(): void
                    {
                        $this->thief->steal($this);
                        parent::beginTransaction();
                    }

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        return new class(parent::prepare($this->thief->read($sql))) extends AbstractStatementMiddleware {
                            #[Override]
                            public function execute(): Result
                            {
                                return new class(parent::execute()) extends AbstractResultMiddleware {
                                    #[Override]
                                    public function fetchFirstColumn(): array
                                    {
                                        return array_map(static fn (mixed $value): mixed => \is_int($value) ? (string) $value : $value, parent::fetchFirstColumn());
                                    }
                                };
                            }
                        };
                    }
                };
            }
        };
    }
}
