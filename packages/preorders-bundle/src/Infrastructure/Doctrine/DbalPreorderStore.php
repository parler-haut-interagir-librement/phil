<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use UnexpectedValueException;

/**
 * Releases and pre-orders kept in two tables through Doctrine DBAL ({@see PreorderTables}).
 */
final readonly class DbalPreorderStore implements PreorderStore
{
    /** Bound as text by default, a boolean would be refused by PostgreSQL. */
    private const array PREORDER_TYPES = ['reminders_stopped' => Types::BOOLEAN];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function findRelease(string $key): ?Release
    {
        /** @var array{expected_on: string, locks_at: string|null, state: string, released_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT expected_on, locks_at, state, released_at FROM '.PreorderTables::RELEASES.' WHERE release_key = ?',
            [$key],
        );

        if (false === $row) {
            return null;
        }

        return Release::restore($key, $this->date($row['expected_on']), $this->maybeDate($row['locks_at']), ReleaseState::from($row['state']), $this->maybeDate($row['released_at']));
    }

    #[Override]
    public function saveRelease(Release $release): void
    {
        $row = [
            'expected_on' => $this->text($release->expectedOn()),
            'locks_at' => $this->maybeText($release->locksAt()),
            'state' => $release->state()->value,
            'released_at' => $this->maybeText($release->releasedAt()),
        ];

        $this->connection->transactional(function () use ($release, $row): void {
            if (false === $this->connection->fetchOne('SELECT 1 FROM '.PreorderTables::RELEASES.' WHERE release_key = ?', [$release->key])) {
                $this->connection->insert(PreorderTables::RELEASES, ['release_key' => $release->key] + $row);
            } else {
                $this->connection->update(PreorderTables::RELEASES, $row, ['release_key' => $release->key]);
            }
        });
    }

    #[Override]
    public function findPreorder(string $orderNumber): ?Preorder
    {
        /** @var array{release_key: string, items: string, placed_at: string, announced_total: int|string, currency: string, state: string, noticed_at: string|null, closed_at: string|null, reminded_at: string|null, reminders_stopped: bool|int|string, notice_requested_at: string|null, cancellation_due_at: string|null, billing_due_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT release_key, items, placed_at, announced_total, currency, state, noticed_at, closed_at, reminded_at, reminders_stopped, notice_requested_at, cancellation_due_at, billing_due_at FROM '.PreorderTables::PREORDERS.' WHERE order_number = ?',
            [$orderNumber],
        );

        if (false === $row) {
            return null;
        }

        return Preorder::restore(
            $orderNumber,
            $row['release_key'],
            $this->lines($row['items']),
            $this->date($row['placed_at']),
            Money::of((int) $row['announced_total'], Currency::of($row['currency'])),
            PreorderState::from($row['state']),
            $this->maybeDate($row['noticed_at']),
            $this->maybeDate($row['closed_at']),
            $this->maybeDate($row['reminded_at']),
            // PostgreSQL gives a boolean, MySQL and SQLite an integer, some drivers its text.
            (bool) $row['reminders_stopped'],
            $this->maybeDate($row['notice_requested_at']),
            $this->maybeDate($row['cancellation_due_at']),
            $this->maybeDate($row['billing_due_at']),
        );
    }

    #[Override]
    public function savePreorder(Preorder $preorder): void
    {
        $row = [
            'release_key' => $preorder->releaseKey,
            'items' => json_encode(array_map(static fn (PreorderLine $line): array => [$line->reference, $line->quantity, $line->delivery->value], $preorder->lines()), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            'placed_at' => $this->text($preorder->placedAt),
            'announced_total' => $preorder->announcedTotal()->minorUnits,
            'currency' => $preorder->announcedTotal()->currency->code,
            'state' => $preorder->state()->value,
            'noticed_at' => $this->maybeText($preorder->noticedAt()),
            'closed_at' => $this->maybeText($preorder->closedAt()),
            'reminded_at' => $this->maybeText($preorder->remindedAt()),
            'reminders_stopped' => $preorder->remindersStopped(),
            'notice_requested_at' => $this->maybeText($preorder->noticeRequestedAt()),
            'cancellation_due_at' => $this->maybeText($preorder->cancellationDueAt()),
            'billing_due_at' => $this->maybeText($preorder->billingDueAt()),
        ];

        $this->connection->transactional(function () use ($preorder, $row): void {
            if (false === $this->connection->fetchOne('SELECT 1 FROM '.PreorderTables::PREORDERS.' WHERE order_number = ?', [$preorder->orderNumber])) {
                $this->connection->insert(PreorderTables::PREORDERS, ['order_number' => $preorder->orderNumber] + $row, self::PREORDER_TYPES);
            } else {
                $this->connection->update(PreorderTables::PREORDERS, $row, ['order_number' => $preorder->orderNumber], self::PREORDER_TYPES);
            }
        });
    }

    #[Override]
    public function openPreorders(string $releaseKey, int $limit): array
    {
        return $this->open($releaseKey, $limit);
    }

    #[Override]
    public function remindablePreorders(string $releaseKey, DateTimeImmutable $remindedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, ' AND NOT reminders_stopped AND COALESCE(reminded_at, placed_at) <= ?', $this->text($remindedBy));
    }

    #[Override]
    public function unnoticedPreorders(string $releaseKey, DateTimeImmutable $requestedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, ' AND noticed_at IS NULL AND (notice_requested_at IS NULL OR notice_requested_at <= ?)', $this->text($requestedBy));
    }

    #[Override]
    public function noticedPreorders(string $releaseKey, DateTimeImmutable $noticedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, ' AND noticed_at <= ?', $this->text($noticedBy));
    }

    #[Override]
    public function unconfirmedCancellations(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            'SELECT order_number FROM '.PreorderTables::PREORDERS.' WHERE release_key = ? AND state = ? AND cancellation_due_at <= ? ORDER BY cancellation_due_at, order_number LIMIT '.$limit,
            [$releaseKey, PreorderState::Cancelled->value, $this->text($dueBy)],
        );
    }

    #[Override]
    public function unconfirmedBillings(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            'SELECT order_number FROM '.PreorderTables::PREORDERS.' WHERE release_key = ? AND state IN (?, ?) AND billing_due_at <= ? ORDER BY billing_due_at, order_number LIMIT '.$limit,
            [$releaseKey, PreorderState::Billed->value, PreorderState::Lapsed->value, $this->text($dueBy)],
        );
    }

    /**
     * The limit is written in the statement, an integer: every bound value is then text.
     *
     * @param string $condition what narrows the open pre-orders, binding `$bound`
     *
     * @return list<string>
     */
    private function open(string $releaseKey, int $limit, string $condition = '', string ...$bound): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            'SELECT order_number FROM '.PreorderTables::PREORDERS.' WHERE release_key = ? AND state = ?'.$condition.' ORDER BY placed_at, order_number LIMIT '.$limit,
            [$releaseKey, PreorderState::Open->value, ...$bound],
        );
    }

    /**
     * @return non-empty-list<PreorderLine>
     */
    private function lines(string $json): array
    {
        $lines = [];

        foreach ((array) json_decode($json, true, 3, \JSON_THROW_ON_ERROR) as $line) {
            if (!\is_array($line) || !\is_string($line[0] ?? null) || !\is_int($line[1] ?? null) || !\is_string($line[2] ?? null)) {
                throw new UnexpectedValueException('A stored pre-order line is not [reference, quantity, delivery].');
            }

            $lines[] = new PreorderLine($line[0], $line[1], Delivery::from($line[2]));
        }

        if ([] === $lines) {
            throw new UnexpectedValueException('A stored pre-order has no line.');
        }

        return $lines;
    }

    private function text(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(PreorderTables::DATE_FORMAT);
    }

    private function maybeText(?DateTimeImmutable $date): ?string
    {
        return $date instanceof DateTimeImmutable ? $this->text($date) : null;
    }

    private function date(string $text): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(PreorderTables::DATE_FORMAT, $text, new DateTimeZone('UTC'));

        return false !== $date ? $date : throw new UnexpectedValueException(\sprintf('"%s" is not a stored date.', $text));
    }

    private function maybeDate(?string $text): ?DateTimeImmutable
    {
        return null === $text ? null : $this->date($text);
    }
}
