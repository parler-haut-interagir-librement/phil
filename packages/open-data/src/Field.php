<?php

declare(strict_types=1);

namespace Phil\OpenData;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\OpenData\Exception\InvalidOpenData;

/**
 * A column of a dataset, as its Table Schema describes it: a name, a type, a title and an optional description.
 */
final readonly class Field
{
    public const int MAX_CELL = 10_000;

    private const string NAME = '/\A[a-z][a-z0-9_]{0,62}\z/';

    private const string INTEGER = '/\A-?(?:0|[1-9]\d{0,17})\z/';

    private const string NUMBER = '/\A-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][-+]?\d{1,3})?\z/';

    /**
     * @throws InvalidOpenData when the name is not lowercase letters, digits and underscores starting with a letter,
     *                         or the title is empty
     */
    public function __construct(
        public string $name,
        public FieldType $type,
        public string $title,
        public ?string $description = null,
    ) {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidOpenData::because('a field name holds 1 to 63 lowercase letters, digits and underscores, starting with a letter');
        }

        foreach (['title' => $title, 'description' => $description ?? 'none'] as $what => $text) {
            if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,500}\z/u', $text) || trim($text) !== $text) {
                throw InvalidOpenData::because(\sprintf('the %s of a field holds 1 to 500 printable characters, without spaces around them', $what));
            }
        }
    }

    /**
     * The text of a cell of this field, as the CSV file holds it; `null` is a missing value, an empty cell.
     *
     * @throws InvalidOpenData when the value does not suit the type of the field
     */
    public function cell(mixed $value): string
    {
        if (null === $value) {
            return '';
        }

        return match ($this->type) {
            FieldType::String => $this->text($value),
            FieldType::Integer => $this->integer($value),
            FieldType::Number => $this->number($value),
            FieldType::Boolean => \is_bool($value) ? ($value ? 'true' : 'false') : throw $this->refused('a boolean'),
            FieldType::Date => $this->date($value),
        };
    }

    private function text(mixed $value): string
    {
        if (!\is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > self::MAX_CELL) {
            throw $this->refused(\sprintf('a UTF-8 text of at most %d characters', self::MAX_CELL));
        }

        return $value;
    }

    private function integer(mixed $value): string
    {
        $text = \is_int($value) ? (string) $value : $value;

        if (!\is_string($text) || 1 !== preg_match(self::INTEGER, $text)) {
            throw $this->refused('an integer');
        }

        return $text;
    }

    private function number(mixed $value): string
    {
        $text = match (true) {
            \is_int($value) => (string) $value,
            \is_float($value) && is_finite($value) => (string) $value,
            default => $value,
        };

        if (!\is_string($text) || 1 !== preg_match(self::NUMBER, $text)) {
            throw $this->refused('a finite number');
        }

        return $text;
    }

    private function date(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (!\is_string($value) || !self::isDay($value)) {
            throw $this->refused('a date in the form YYYY-MM-DD');
        }

        return $value;
    }

    /**
     * Whether the text is a day of the calendar in the form `YYYY-MM-DD`.
     */
    public static function isDay(string $text): bool
    {
        // createFromFormat() throws on a NUL byte, hence the pattern first; the round trip then refuses what it quietly
        // carries over, as 2026-02-30.
        if (1 !== preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $text)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $text;
    }

    private function refused(string $expected): InvalidOpenData
    {
        return InvalidOpenData::because(\sprintf('the field "%s" holds %s', $this->name, $expected));
    }
}
