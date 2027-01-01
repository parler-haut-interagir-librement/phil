<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;
use Phil\CouponsBundle\Domain\Values;
use Psr\Clock\ClockInterface;

/**
 * The codes sent, in a table of CouponTables: the code and the moment, never the person.
 */
final readonly class DbalCouponDeliveries implements CouponDeliveries
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function wasSent(Code $code): bool
    {
        return false !== $this->connection->fetchOne('SELECT code FROM '.CouponTables::DELIVERIES.' WHERE code = ?', [$code->value]);
    }

    #[Override]
    public function recordSent(Code $code): void
    {
        $sentAt = Values::date($this->clock->now());

        try {
            // Looked for first: a refused insertion ends the transaction of PostgreSQL.
            $this->wasSent($code)
                ? $this->connection->update(CouponTables::DELIVERIES, ['sent_at' => $sentAt], ['code' => $code->value])
                : $this->connection->insert(CouponTables::DELIVERIES, ['code' => $code->value, 'sent_at' => $sentAt]);
        } catch (UniqueConstraintViolationException) {
            // Another process sent it at the same moment, and recorded it.
        }
    }
}
