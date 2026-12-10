<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use UnexpectedValueException;

/**
 * The figures in the two tables of FigureTables, through Doctrine DBAL. A day is replaced in one transaction: its rows
 * deleted, then written again, so that a failure leaves the day as it was.
 */
final readonly class DbalFigureStore implements FigureStoreInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function replaceDay(string $property, SearchType $type, DayFigures $totals, array $rows): void
    {
        $where = ['property' => $property, 'search_type' => $type->value, 'day' => $totals->day];

        $this->connection->transactional(function () use ($where, $totals, $rows): void {
            $this->connection->delete(FigureTables::DAYS, $where);
            $this->connection->delete(FigureTables::ROWS, $where);
            $this->connection->insert(FigureTables::DAYS, $where + $this->figures($totals->clicks, $totals->impressions, $totals->ctr, $totals->position, $totals->provisional), self::TYPES);

            foreach ($rows as $row) {
                $keys = json_encode($row->keys, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
                $this->connection->insert(
                    FigureTables::ROWS,
                    $where + ['key_hash' => hash('sha256', $keys), 'row_keys' => $keys] + $this->figures($row->clicks, $row->impressions, $row->ctr, $row->position, $row->provisional),
                    self::TYPES,
                );
            }
        });
    }

    #[Override]
    public function lastFinalDay(string $property, SearchType $type): ?string
    {
        $day = $this->connection->fetchOne(
            'SELECT MAX(day) FROM '.FigureTables::DAYS.' WHERE property = ? AND search_type = ? AND provisional = ?',
            [$property, $type->value, false],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::BOOLEAN],
        );

        return \is_string($day) ? $day : null;
    }

    #[Override]
    public function days(string $property, SearchType $type, DateRange $range): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT day, clicks, impressions, ctr, position, provisional FROM '.FigureTables::DAYS.' WHERE property = ? AND search_type = ? AND day >= ? AND day <= ? ORDER BY day',
            [$property, $type->value, $range->start, $range->end],
        );

        return array_map(
            static fn (array $row): DayFigures => new DayFigures(self::text($row['day']), self::integer($row['clicks']), self::integer($row['impressions']), self::number($row['ctr']), self::number($row['position']), (bool) $row['provisional']),
            $rows,
        );
    }

    #[Override]
    public function rows(string $property, SearchType $type, string $day): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT row_keys, clicks, impressions, ctr, position, provisional FROM '.FigureTables::ROWS.' WHERE property = ? AND search_type = ? AND day = ? ORDER BY clicks DESC, impressions DESC, key_hash',
            [$property, $type->value, $day],
        );

        return array_map(
            static fn (array $row): Row => new Row(self::keys($row['row_keys']), self::integer($row['clicks']), self::integer($row['impressions']), self::number($row['ctr']), self::number($row['position']), (bool) $row['provisional']),
            $rows,
        );
    }

    #[Override]
    public function forget(string $property): void
    {
        $this->connection->transactional(function () use ($property): void {
            foreach (FigureTables::ALL as $table) {
                $this->connection->delete($table, ['property' => $property]);
            }
        });
    }

    private const array TYPES = ['provisional' => ParameterType::BOOLEAN];

    /**
     * @return array{clicks: int, impressions: int, ctr: float, position: float, provisional: bool}
     */
    private function figures(int $clicks, int $impressions, float $ctr, float $position, bool $provisional): array
    {
        return ['clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $ctr, 'position' => $position, 'provisional' => $provisional];
    }

    /**
     * @return array<string, string>
     */
    private static function keys(mixed $json): array
    {
        $keys = json_decode(self::text($json), true, 2, \JSON_THROW_ON_ERROR);

        if (!\is_array($keys)) {
            throw new UnexpectedValueException('The keys of a stored row are a JSON object.');
        }

        $read = [];

        foreach ($keys as $dimension => $key) {
            if (!\is_string($dimension) || !\is_string($key)) {
                throw new UnexpectedValueException('The keys of a stored row are text by dimension.');
            }

            $read[$dimension] = $key;
        }

        return $read;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw new UnexpectedValueException('A stored column is not text.');
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new UnexpectedValueException('A stored count is not a number.');
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : throw new UnexpectedValueException('A stored figure is not a number.');
    }
}
