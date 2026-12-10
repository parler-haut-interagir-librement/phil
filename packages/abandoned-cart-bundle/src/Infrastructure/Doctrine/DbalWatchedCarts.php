<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;

/**
 * The watched carts in the table of AbandonedCartTables, through Doctrine DBAL. A cart is saved in one upsert on
 * PostgreSQL, SQLite, MySQL and MariaDB: an insert that fails on a taken key aborts the transaction it runs in on
 * PostgreSQL, so two requests racing to watch the same cart must not lean on catching it.
 */
final readonly class DbalWatchedCarts implements WatchedCarts
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $orderNumber): ?WatchedCart
    {
        return $this->one('order_number', $orderNumber);
    }

    #[Override]
    public function save(WatchedCart $cart): void
    {
        $columns = [
            'order_number' => $cart->orderNumber,
            'address' => $cart->address->value,
            'last_activity_at' => Row::date($cart->lastActivityAt),
            'language' => $cart->language?->value,
            'reminded_at' => Row::date($cart->remindedAt),
            'reopen_hash' => $cart->reopenHash,
            'reopen_until' => Row::date($cart->reopenUntil),
            'unsubscribe_hash' => $cart->unsubscribeHash,
            'unsubscribe_until' => Row::date($cart->unsubscribeUntil),
            'watch_end' => $cart->end?->value,
            'ended_at' => Row::date($cart->endedAt),
        ];
        $platform = $this->connection->getDatabasePlatform();
        $table = AbandonedCartTables::WATCHES;

        if ($platform instanceof PostgreSQLPlatform || $platform instanceof SQLitePlatform) {
            $this->upsert($columns, ' ON CONFLICT (order_number) DO UPDATE SET '.$this->merge(static fn (string $column): string => 'excluded.'.$column, static fn (string $column): string => $table.'.'.$column));
        } elseif ($platform instanceof AbstractMySQLPlatform) {
            // VALUES() rather than a row alias, which MariaDB does not know.
            $this->upsert($columns, ' ON DUPLICATE KEY UPDATE '.$this->merge(static fn (string $column): string => 'VALUES('.$column.')', static fn (string $column): string => $column));
        } else {
            $this->updateOrInsert($columns);
        }
    }

    #[Override]
    public function remove(string $orderNumber): void
    {
        $this->connection->delete(AbandonedCartTables::WATCHES, ['order_number' => $orderNumber]);
    }

    #[Override]
    public function ofAddress(EmailAddress $address): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.AbandonedCartTables::WATCHES.' WHERE address = ? ORDER BY order_number', [$address->value]);

        return array_map(fn (array $row): WatchedCart => $this->cart(new Row($row)), $rows);
    }

    #[Override]
    public function findByReopenHash(string $hash): ?WatchedCart
    {
        return $this->one('reopen_hash', $hash);
    }

    #[Override]
    public function findByUnsubscribeHash(string $hash): ?WatchedCart
    {
        return $this->one('unsubscribe_hash', $hash);
    }

    #[Override]
    public function due(DateTimeImmutable $idleSince, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('*')
            ->from(AbandonedCartTables::WATCHES)
            ->where('reminded_at IS NULL', 'watch_end IS NULL', 'last_activity_at <= :idleSince')
            ->orderBy('last_activity_at')
            ->addOrderBy('order_number')
            ->setParameter('idleSince', Row::date($idleSince))
            ->setMaxResults($limit)
            ->fetchAllAssociative();

        $carts = [];

        foreach ($rows as $row) {
            $carts[] = $this->cart(new Row($row));
        }

        return $carts;
    }

    #[Override]
    public function purgeable(DateTimeImmutable $remindedBefore, int $limit): array
    {
        /** @var list<string> */
        return $this->connection->createQueryBuilder()
            ->select('order_number')
            ->from(AbandonedCartTables::WATCHES)
            ->where('(reminded_at IS NULL AND watch_end IS NOT NULL) OR reminded_at < :remindedBefore')
            ->orderBy('order_number')
            ->setParameter('remindedBefore', Row::date($remindedBefore))
            ->setMaxResults($limit)
            ->fetchFirstColumn();
    }

    /**
     * @param array<string, ?string> $columns
     */
    private function upsert(array $columns, string $onConflict): void
    {
        $this->connection->executeStatement(
            \sprintf('INSERT INTO %s (%s) VALUES (%s)%s', AbandonedCartTables::WATCHES, implode(', ', array_keys($columns)), implode(', ', array_map(static fn (): string => '?', $columns)), $onConflict),
            array_values($columns),
        );
    }

    /**
     * Where no single statement upserts: the insert that loses a race to the same cart is merged into the winner's row.
     *
     * @param array<string, ?string> $columns
     */
    private function updateOrInsert(array $columns): void
    {
        $update = \sprintf('UPDATE %s SET %s WHERE order_number = :order_number', AbandonedCartTables::WATCHES, $this->merge(static fn (string $column): string => ':'.$column, static fn (string $column): string => $column));

        if (0 < $this->connection->executeStatement($update, $columns)) {
            return;
        }

        try {
            $this->connection->insert(AbandonedCartTables::WATCHES, $columns);
        } catch (UniqueConstraintViolationException) {
            $this->connection->executeStatement($update, $columns);
        }
    }

    /**
     * The assignments that merge a saved cart into its row. A save never takes back what another process stored
     * first: the reminder and its address, the end, a later activity. MySQL assigns from left to right, each
     * assignment seeing the ones before: the columns a condition reads are assigned last.
     *
     * @param Closure(string): string $new the value being saved of a column
     * @param Closure(string): string $old the value the row holds
     */
    private function merge(Closure $new, Closure $old): string
    {
        $untilReminded = static fn (string $column): string => \sprintf('%s = CASE WHEN %s IS NULL THEN %s ELSE %s END', $column, $old('reminded_at'), $new($column), $old($column));
        $untilEnded = static fn (string $column): string => \sprintf('%s = CASE WHEN %s IS NULL THEN %s ELSE %s END', $column, $old('watch_end'), $new($column), $old($column));

        return implode(', ', [
            \sprintf('last_activity_at = CASE WHEN %1$s > %2$s THEN %1$s ELSE %2$s END', $new('last_activity_at'), $old('last_activity_at')),
            $untilReminded('address'),
            $untilReminded('language'),
            $untilReminded('reopen_hash'),
            $untilReminded('reopen_until'),
            $untilReminded('unsubscribe_hash'),
            $untilReminded('unsubscribe_until'),
            $untilReminded('reminded_at'),
            $untilEnded('ended_at'),
            $untilEnded('watch_end'),
        ]);
    }

    private function one(string $column, string $value): ?WatchedCart
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.AbandonedCartTables::WATCHES.' WHERE '.$column.' = ?', [$value]);

        return false === $row ? null : $this->cart(new Row($row));
    }

    private function cart(Row $row): WatchedCart
    {
        $end = $row->optionalText('watch_end');
        $language = $row->optionalText('language');

        return WatchedCart::restore(
            $row->text('order_number'),
            EmailAddress::fromString($row->text('address')),
            $row->dateOf('last_activity_at'),
            $row->optionalDate('reminded_at'),
            $row->optionalText('reopen_hash'),
            $row->optionalDate('reopen_until'),
            $row->optionalText('unsubscribe_hash'),
            $row->optionalDate('unsubscribe_until'),
            null === $end ? null : WatchEnd::from($end),
            $row->optionalDate('ended_at'),
            null === $language ? null : CustomerLanguage::fromString($language),
        );
    }
}
