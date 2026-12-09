<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use JsonException;
use Override;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use UnexpectedValueException;

/**
 * Shopping lists in one table through Doctrine DBAL. A write names the version the list was read at, so that two
 * buyers of one account saving the same list at once never lose a change silently: the second is refused.
 */
final readonly class DbalShoppingLists implements ShoppingListRepository
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $id): ?ShoppingList
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.QuickOrderTables::LISTS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->list($row);
    }

    #[Override]
    public function listsOf(string $owner, int $limit = 100): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.QuickOrderTables::LISTS.' WHERE owner = ? ORDER BY created_at, id LIMIT ?',
            [$owner, max(0, $limit)],
            [ParameterType::STRING, ParameterType::INTEGER],
        );

        return array_map($this->list(...), $rows);
    }

    #[Override]
    public function countOf(string $owner): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM '.QuickOrderTables::LISTS.' WHERE owner = ?', [$owner]);

        return is_numeric($count) ? (int) $count : 0;
    }

    #[Override]
    public function save(ShoppingList $list): void
    {
        $version = $list->version();
        $lines = [];

        foreach ($list->lines() as $line) {
            $lines[$line->reference->value()] = $line->quantity;
        }

        $row = [
            'name' => $list->name(),
            'items' => json_encode((object) $lines, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            'changed_at' => $this->date($list->changedAt()),
            'version' => $version + 1,
        ];

        if (0 === $version) {
            try {
                $this->connection->insert(QuickOrderTables::LISTS, $row + ['id' => $list->id, 'owner' => $list->owner, 'created_at' => $this->date($list->createdAt)]);
            } catch (UniqueConstraintViolationException) {
                throw QuickOrderRefused::changedMeanwhile($list->id);
            }
        } elseif (1 !== (int) $this->connection->update(QuickOrderTables::LISTS, $row, ['id' => $list->id, 'version' => $version])) {
            throw QuickOrderRefused::changedMeanwhile($list->id);
        }

        $list->storedAs($version + 1);
    }

    #[Override]
    public function remove(ShoppingList $list): void
    {
        $this->connection->delete(QuickOrderTables::LISTS, ['id' => $list->id]);
    }

    private function date(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function list(array $row): ShoppingList
    {
        return ShoppingList::stored(
            $this->text($row, 'id'),
            $this->text($row, 'owner'),
            $this->text($row, 'name'),
            $this->lines($this->text($row, 'items')),
            $this->dateOf($row, 'created_at'),
            $this->dateOf($row, 'changed_at'),
            is_numeric($row['version'] ?? null) ? (int) $row['version'] : throw new UnexpectedValueException('The column version is not a number.'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw new UnexpectedValueException(\sprintf('The column %s is not text.', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function dateOf(array $row, string $column): DateTimeImmutable
    {
        $text = $this->text($row, $column);
        $date = DateTimeImmutable::createFromFormat(self::DATE, $text, new DateTimeZone('UTC'));

        return false === $date ? throw new UnexpectedValueException(\sprintf('"%s" in the column %s is not a date.', $text, $column)) : $date;
    }

    /**
     * @return array<string, int>
     */
    private function lines(string $json): array
    {
        try {
            $lines = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new UnexpectedValueException('The column items is not JSON.', previous: $jsonException);
        }

        if (!\is_array($lines)) {
            throw new UnexpectedValueException('The column items is not a JSON object.');
        }

        $checked = [];

        foreach ($lines as $reference => $quantity) {
            if (!\is_string($reference) || !\is_int($quantity)) {
                throw new UnexpectedValueException('The column items holds units by reference.');
            }

            $checked[$reference] = $quantity;
        }

        return $checked;
    }
}
