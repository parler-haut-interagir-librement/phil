<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\LateFee;
use Phil\Money\Currency;
use Phil\Money\Money;
use UnexpectedValueException;

/**
 * The columns of a row read back with their types: drivers give integers as strings, and a row that is not what the
 * tables hold is refused rather than guessed at.
 *
 * @internal
 */
final readonly class Row
{
    private const int MICROSECONDS = 1_000_000;

    /**
     * @param array<string, mixed> $row
     */
    public function __construct(
        private array $row,
    ) {
    }

    /**
     * @throws UnexpectedValueException when the column is not a text
     */
    public function string(string $column): string
    {
        return $this->optional($column) ?? throw $this->unreadable($column);
    }

    /**
     * @throws UnexpectedValueException when the column is neither null nor a text
     */
    public function optional(string $column): ?string
    {
        $value = $this->row[$column] ?? null;

        return null === $value || \is_string($value) ? $value : throw $this->unreadable($column);
    }

    /**
     * @throws UnexpectedValueException when the column is not a whole number
     */
    public function integer(string $column): int
    {
        return $this->number($column) ?? throw $this->unreadable($column);
    }

    /**
     * @throws UnexpectedValueException when the column is neither null nor a whole number
     */
    public function number(string $column): ?int
    {
        $value = $this->row[$column] ?? null;

        if (null === $value || \is_int($value)) {
            return $value;
        }

        if (!\is_string($value) || 1 !== preg_match('/^-?\d{1,19}$/D', $value)) {
            throw $this->unreadable($column);
        }

        return (int) $value;
    }

    /**
     * The moment a column of microseconds since the Unix epoch holds, in UTC.
     *
     * @throws UnexpectedValueException when the column is neither null nor a whole number
     */
    public function moment(string $column): ?DateTimeImmutable
    {
        $microseconds = $this->number($column);

        if (null === $microseconds) {
            return null;
        }

        return new DateTimeImmutable('@'.intdiv($microseconds, self::MICROSECONDS))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setMicrosecond($microseconds % self::MICROSECONDS);
    }

    /**
     * @throws UnexpectedValueException when the column is not a whole number
     */
    public function money(string $column, ?Currency $currency): ?Money
    {
        $amount = $this->number($column);

        if (null === $amount) {
            return null;
        }

        return Money::of($amount, $currency ?? throw $this->unreadable('currency'));
    }

    public function currency(): ?Currency
    {
        $code = $this->optional('currency');

        return null === $code ? null : Currency::of($code);
    }

    public function lateFee(?Currency $currency): ?LateFee
    {
        $amount = $this->money('late_amount', $currency);

        return $amount instanceof Money
            ? new LateFee($amount, $this->integer('late_every'), $this->integer('late_grace'), $this->money('late_maximum', $currency))
            : null;
    }

    /**
     * @throws UnexpectedValueException when the photos are not a list of texts
     */
    public function evidence(): Evidence
    {
        try {
            $photos = json_decode($this->string('photos'), true, flags: \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw $this->unreadable('photos');
        }

        if (!\is_array($photos) || !array_is_list($photos)) {
            throw $this->unreadable('photos');
        }

        $identifiers = [];

        foreach ($photos as $photo) {
            $identifiers[] = \is_string($photo) ? $photo : throw $this->unreadable('photos');
        }

        return new Evidence($this->optional('note'), $identifiers);
    }

    /**
     * A moment as the microseconds since the Unix epoch a column keeps.
     */
    public static function microseconds(DateTimeImmutable $moment): int
    {
        return $moment->getTimestamp() * self::MICROSECONDS + $moment->getMicrosecond();
    }

    private function unreadable(string $column): UnexpectedValueException
    {
        return new UnexpectedValueException(\sprintf('The column "%s" of the rentals does not hold what the bundle writes.', $column));
    }
}
