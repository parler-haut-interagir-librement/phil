<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Internal;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The strict reading of a stored group: an unknown key, a wrong type or a broken rule is refused with its place, such
 * as `expenses[2].split.weights[1]`, and nothing is guessed.
 *
 * @internal
 */
final class Reader
{
    /** A group full of expenses and settlements with long titles stays under it: larger is refused before parsing. */
    public const int MAX_BYTES = 8 * 1024 * 1024;

    private const int MAX_DEPTH = 6;

    private const string MOMENT = 'Y-m-d\TH:i:s\Z';

    private const string DAY = 'Y-m-d';

    /**
     * @throws InvalidGroup when the text is too large or not JSON
     */
    public static function json(string $json): mixed
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidGroup::because(\sprintf('the stored group is larger than %d bytes', self::MAX_BYTES));
        }

        try {
            return json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidGroup::because(\sprintf('the stored group is not JSON: %s', $jsonException->getMessage()));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function write(array $data): string
    {
        return json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    public static function writeMoment(DateTimeImmutable $moment): string
    {
        return $moment->format(self::MOMENT);
    }

    public static function writeDay(DateTimeImmutable $day): string
    {
        return $day->format(self::DAY);
    }

    /**
     * A moment as `writeMoment()` writes it, in UTC to the second; 30 February is refused, never moved to March.
     */
    public static function moment(mixed $data, string $path): DateTimeImmutable
    {
        return self::date($data, $path, self::MOMENT, 'a moment written YYYY-MM-DDThh:mm:ssZ');
    }

    /**
     * A day as `writeDay()` writes it; 30 February is refused. The time of day it carries is the expense's to drop.
     */
    public static function day(mixed $data, string $path): DateTimeImmutable
    {
        return self::date($data, $path, self::DAY, 'a day written YYYY-MM-DD');
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, mixed>
     */
    public static function object(mixed $data, string $path, array $required, array $optional = []): array
    {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidGroup::at($path, 'not an object');
        }

        $object = [];

        foreach ($required as $key) {
            if (!\array_key_exists($key, $data)) {
                throw InvalidGroup::at($path, \sprintf('no "%s"', $key));
            }

            $object[$key] = $data[$key];
        }

        foreach ($optional as $key) {
            if (\array_key_exists($key, $data)) {
                $object[$key] = $data[$key];
            }
        }

        foreach (array_keys($data) as $key) {
            if (!\array_key_exists($key, $object)) {
                throw InvalidGroup::at($path, \sprintf('an unknown key "%s"', $key));
            }
        }

        return $object;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $data, string $path): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidGroup::at($path, 'not a list');
        }

        return $data;
    }

    public static function string(mixed $data, string $path): string
    {
        if (!\is_string($data)) {
            throw InvalidGroup::at($path, 'not a string');
        }

        return $data;
    }

    public static function int(mixed $data, string $path): int
    {
        if (!\is_int($data)) {
            throw InvalidGroup::at($path, 'not an integer');
        }

        return $data;
    }

    public static function currency(mixed $data, string $path): Currency
    {
        $code = self::string($data, $path);

        try {
            return Currency::of($code);
        } catch (MoneyException) {
            throw InvalidGroup::at($path, \sprintf('"%s" is not a known currency', $code));
        }
    }

    /**
     * An amount as `Money::toDecimal()` writes it, such as "12.50".
     */
    public static function money(mixed $data, Currency $currency, string $path): Money
    {
        $amount = self::string($data, $path);

        try {
            return Money::ofDecimal($amount, $currency);
        } catch (MoneyException) {
            throw InvalidGroup::at($path, \sprintf('"%s" is not an amount of %s', $amount, $currency->code));
        }
    }

    /**
     * Runs a constructor, and gives the rule it breaks the place of the part it builds.
     *
     * @template T
     *
     * @param Closure(): T $build
     *
     * @return T
     */
    public static function build(string $path, Closure $build): mixed
    {
        try {
            return $build();
        } catch (InvalidGroup $invalidGroup) {
            if ('' !== $invalidGroup->path || '' === $path) {
                throw $invalidGroup;
            }

            throw InvalidGroup::at($path, $invalidGroup->reason);
        }
    }

    private static function date(mixed $data, string $path, string $format, string $what): DateTimeImmutable
    {
        $text = self::string($data, $path);
        $date = DateTimeImmutable::createFromFormat($format, $text, new DateTimeZone('UTC'));

        if (false === $date || $date->format($format) !== $text) {
            throw InvalidGroup::at($path, \sprintf('"%s" is not %s', $text, $what));
        }

        return $date;
    }
}
