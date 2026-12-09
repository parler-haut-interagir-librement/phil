<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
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
        /** @var array{release_key: string, items: string, placed_at: string, state: string, closed_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT release_key, items, placed_at, state, closed_at FROM '.PreorderTables::PREORDERS.' WHERE order_number = ?',
            [$orderNumber],
        );

        if (false === $row) {
            return null;
        }

        return Preorder::restore($orderNumber, $row['release_key'], $this->lines($row['items']), $this->date($row['placed_at']), PreorderState::from($row['state']), $this->maybeDate($row['closed_at']));
    }

    #[Override]
    public function savePreorder(Preorder $preorder): void
    {
        $row = [
            'release_key' => $preorder->releaseKey,
            'items' => json_encode(array_map(static fn (PreorderLine $line): array => [$line->reference, $line->quantity, $line->delivery->value], $preorder->lines()), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            'placed_at' => $this->text($preorder->placedAt),
            'state' => $preorder->state()->value,
            'closed_at' => $this->maybeText($preorder->closedAt()),
        ];

        $this->connection->transactional(function () use ($preorder, $row): void {
            if (false === $this->connection->fetchOne('SELECT 1 FROM '.PreorderTables::PREORDERS.' WHERE order_number = ?', [$preorder->orderNumber])) {
                $this->connection->insert(PreorderTables::PREORDERS, ['order_number' => $preorder->orderNumber] + $row);
            } else {
                $this->connection->update(PreorderTables::PREORDERS, $row, ['order_number' => $preorder->orderNumber]);
            }
        });
    }

    #[Override]
    public function openPreorders(string $releaseKey, int $limit): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            'SELECT order_number FROM '.PreorderTables::PREORDERS.' WHERE release_key = ? AND state = ? ORDER BY placed_at, order_number LIMIT ?',
            [$releaseKey, PreorderState::Open->value, $limit],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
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
