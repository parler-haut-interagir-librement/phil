<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal;

use DateTimeInterface;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Violation;
use Phil\CustomFields\ViolationCode;

/**
 * Reads one entered value as its field's type: the value kept, or why it is refused. The value is never empty: the
 * validator handles a missing value before.
 *
 * @internal
 */
final readonly class Normalizer
{
    /**
     * @return array{int|string|bool|list<string>|null, ?Violation}
     */
    public static function normalize(Field $field, mixed $raw): array
    {
        return match ($field->type) {
            FieldType::Text, FieldType::LongText => self::text($field, $raw),
            FieldType::Integer => self::integer($field, $raw),
            FieldType::Decimal => self::decimal($field, $raw),
            FieldType::Boolean => self::boolean($field, $raw),
            FieldType::Date => self::date($field, $raw),
            FieldType::Choice => self::choice($field, $raw),
            FieldType::MultiChoice => self::choices($field, $raw),
            FieldType::Formula => [null, new Violation($field->key, ViolationCode::Computed)],
        };
    }

    /**
     * Whether a date is a real `YYYY-MM-DD` day.
     */
    public static function isDate(string $date): bool
    {
        return 1 === preg_match('/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})$/D', $date, $parts)
            && checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year']);
    }

    /**
     * @return array{?string, ?Violation}
     */
    private static function text(Field $field, mixed $raw): array
    {
        if (!\is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        $controls = FieldType::Text === $field->type ? '/[\x00-\x08\x0A-\x1F\x7F]/' : '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

        if (1 === preg_match($controls, $raw)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        $length = mb_strlen($raw, 'UTF-8');

        if (\is_int($field->min) && $length < $field->min) {
            return [null, new Violation($field->key, ViolationCode::TooShort, (string) $field->min)];
        }

        $max = $field->maxLength();

        if ($length > $max) {
            return [null, new Violation($field->key, ViolationCode::TooLong, (string) $max)];
        }

        return [$raw, null];
    }

    /**
     * @return array{?int, ?Violation}
     */
    private static function integer(Field $field, mixed $raw): array
    {
        if (\is_string($raw) && 1 === preg_match('/^-?\d{1,18}$/D', $raw)) {
            $raw = (int) $raw;
        }

        if (!\is_int($raw)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        $violation = self::bounds($field, $raw);

        return $violation instanceof Violation ? [null, $violation] : [$raw, null];
    }

    /**
     * @return array{?string, ?Violation}
     */
    private static function decimal(Field $field, mixed $raw): array
    {
        if (\is_int($raw) || (\is_float($raw) && is_finite($raw))) {
            $raw = (string) $raw;
        }

        if (!\is_string($raw) || 1 !== preg_match('/^(-?)(\d{1,18})(?:\.(\d{1,32}))?$/D', $raw, $parts)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        $decimals = rtrim($parts[3] ?? '', '0');

        if (\strlen($decimals) > $field->scale) {
            return [null, new Violation($field->key, ViolationCode::TooPrecise, (string) $field->scale)];
        }

        $whole = ltrim($parts[2], '0');
        $number = ('' === $whole ? '0' : $whole).(0 === $field->scale ? '' : '.'.str_pad($decimals, $field->scale, '0'));

        if ('-' === $parts[1] && '' !== trim($number, '0.')) {
            $number = '-'.$number;
        }

        $violation = self::bounds($field, (float) $number);

        return $violation instanceof Violation ? [null, $violation] : [$number, null];
    }

    /**
     * @return array{?bool, ?Violation}
     */
    private static function boolean(Field $field, mixed $raw): array
    {
        return match ($raw) {
            true, 1, '1', 'true' => [true, null],
            false, 0, '0', 'false' => [false, null],
            default => [null, new Violation($field->key, ViolationCode::Invalid)],
        };
    }

    /**
     * @return array{?string, ?Violation}
     */
    private static function date(Field $field, mixed $raw): array
    {
        if ($raw instanceof DateTimeInterface) {
            $raw = $raw->format('Y-m-d');
        }

        if (!\is_string($raw) || !self::isDate($raw)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        if (\is_string($field->min) && strcmp($raw, $field->min) < 0) {
            return [null, new Violation($field->key, ViolationCode::BelowMinimum, $field->min)];
        }

        if (\is_string($field->max) && strcmp($raw, $field->max) > 0) {
            return [null, new Violation($field->key, ViolationCode::AboveMaximum, $field->max)];
        }

        return [$raw, null];
    }

    /**
     * @return array{?string, ?Violation}
     */
    private static function choice(Field $field, mixed $raw): array
    {
        if (!\is_string($raw)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        if (!\in_array($raw, $field->choices, true)) {
            return [null, new Violation($field->key, ViolationCode::NotAChoice)];
        }

        return [$raw, null];
    }

    /**
     * @return array{?list<string>, ?Violation}
     */
    private static function choices(Field $field, mixed $raw): array
    {
        if (!\is_array($raw) || !array_is_list($raw)) {
            return [null, new Violation($field->key, ViolationCode::Invalid)];
        }

        $seen = [];
        $kept = [];

        foreach ($raw as $choice) {
            if (!\is_string($choice)) {
                return [null, new Violation($field->key, ViolationCode::Invalid)];
            }

            if (!\in_array($choice, $field->choices, true)) {
                return [null, new Violation($field->key, ViolationCode::NotAChoice)];
            }

            if (isset($seen[$choice])) {
                return [null, new Violation($field->key, ViolationCode::Duplicate)];
            }

            $seen[$choice] = true;
            $kept[] = $choice;
        }

        $count = \count($raw);

        if (\is_int($field->min) && $count < $field->min) {
            return [null, new Violation($field->key, ViolationCode::TooShort, (string) $field->min)];
        }

        if (\is_int($field->max) && $count > $field->max) {
            return [null, new Violation($field->key, ViolationCode::TooLong, (string) $field->max)];
        }

        return [$kept, null];
    }

    private static function bounds(Field $field, int|float $number): ?Violation
    {
        if (null !== $field->min && $number < $field->min) {
            return new Violation($field->key, ViolationCode::BelowMinimum, (string) $field->min);
        }

        if (null !== $field->max && $number > $field->max) {
            return new Violation($field->key, ViolationCode::AboveMaximum, (string) $field->max);
        }

        return null;
    }
}
