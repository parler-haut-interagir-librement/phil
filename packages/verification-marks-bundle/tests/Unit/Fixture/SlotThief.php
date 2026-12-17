<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

/**
 * Another request that takes a place of a subject between the store's read of the free places and its insert: armed,
 * it commits its standing mark when the store opens the transaction of the insert, once.
 */
final class SlotThief implements Middleware
{
    /** @var list<string> */
    private array $theft = [];

    /**
     * @param non-empty-string $subject
     */
    public function arm(string $subject, int $slot): void
    {
        $this->theft[] = \sprintf(
            "INSERT INTO phil_verification_marks (id, subject_type, subject_id, kind, claim, standing_key, standing_slot, issued_at, checked_at) VALUES ('stolen-%d', 'member', '%s', 'granted', 'Stolen', '%s', %d, '2026-06-01 10:00:00', '2026-06-01 10:00:00')",
            $slot,
            $subject,
            hash('sha256', 'stolen'.$slot),
            $slot,
        );
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        $thief = $this;

        return new class($driver, $thief) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly SlotThief $thief)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                $thief = $this->thief;

                return new class(parent::connect($params), $thief) extends AbstractConnectionMiddleware {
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
                };
            }
        };
    }

    /**
     * Commits the armed mark, if any, before the transaction begins.
     */
    public function steal(DriverConnection $connection): void
    {
        $theft = array_shift($this->theft);

        if (null !== $theft) {
            $connection->exec($theft);
        }
    }
}
