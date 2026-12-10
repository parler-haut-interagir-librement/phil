<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * Reads and writes the columns of the package's tables: dates as UTC text to the microsecond.
 *
 * @internal
 */
final readonly class Row
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    /**
     * @param array<string, mixed> $row
     */
    public function __construct(
        private array $row,
    ) {
    }

    public static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }

    public function text(string $column): string
    {
        return $this->optionalText($column) ?? throw new UnexpectedValueException(\sprintf('The column %s is not text.', $column));
    }

    public function optionalText(string $column): ?string
    {
        $value = $this->row[$column] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function dateOf(string $column): DateTimeImmutable
    {
        return $this->optionalDate($column) ?? throw new UnexpectedValueException(\sprintf('The column %s is not a date.', $column));
    }

    public function optionalDate(string $column): ?DateTimeImmutable
    {
        $text = $this->optionalText($column);

        if (null === $text) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(self::DATE, $text, new DateTimeZone('UTC'));

        return false === $date ? throw new UnexpectedValueException(\sprintf('"%s" in the column %s is not a date.', $text, $column)) : $date;
    }
}
