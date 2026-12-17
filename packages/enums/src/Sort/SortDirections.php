<?php

declare(strict_types=1);

namespace Phil\Enums\Sort;

use Closure;
use SortDirection;
use ValueError;

/**
 * What PHP's `\SortDirection` lacks to cross a query string and a `usort()`: a lenient reading of `asc` or `desc`,
 * the word written back, the reverse, and the comparison. The enum itself is the one Doctrine's ORM and Collections
 * take; `symfony/polyfill-php86` declares it before PHP 8.6.
 *
 * ```php
 * $direction = SortDirections::parse($request->query->getString('order', 'asc'), ignoreCase: true);
 * $query->orderBy('event.startsAt', $direction);
 * usort($events, SortDirections::comparator($direction));
 * ```
 */
final class SortDirections
{
    /** Each spelling read: the word of an address, the case's name, then its aliases. */
    private const array SPELLINGS = [
        'asc' => SortDirection::Ascending,
        'Ascending' => SortDirection::Ascending,
        'ascending' => SortDirection::Ascending,
        'up' => SortDirection::Ascending,
        'desc' => SortDirection::Descending,
        'Descending' => SortDirection::Descending,
        'descending' => SortDirection::Descending,
        'down' => SortDirection::Descending,
    ];

    /**
     * The direction this input stands for: `asc`, `desc`, a case's name, `ascending`, `descending`, `up` or `down`.
     *
     * @throws ValueError when it stands for none
     */
    public static function parse(string $input, bool $ignoreCase = false): SortDirection
    {
        return self::tryParse($input, $ignoreCase) ?? throw new ValueError(\sprintf('"%s" is not a sort direction.', $input));
    }

    /**
     * The direction this input stands for, or `null`.
     */
    public static function tryParse(string $input, bool $ignoreCase = false): ?SortDirection
    {
        return self::SPELLINGS[$ignoreCase ? strtolower($input) : $input] ?? null;
    }

    /**
     * The word of an address, which `parse()` reads back.
     *
     * @return 'asc'|'desc'
     */
    public static function toQuery(SortDirection $direction): string
    {
        return SortDirection::Descending === $direction ? 'desc' : 'asc';
    }

    public static function descendingIf(bool $descending): SortDirection
    {
        return $descending ? SortDirection::Descending : SortDirection::Ascending;
    }

    public static function reverse(SortDirection $direction): SortDirection
    {
        return self::descendingIf(SortDirection::Ascending === $direction);
    }

    /**
     * The comparison of two values in this direction, with `<=>`.
     */
    public static function compare(SortDirection $direction, mixed $a, mixed $b): int
    {
        return SortDirection::Descending === $direction ? $b <=> $a : $a <=> $b;
    }

    /**
     * The comparison in this direction, for `usort()`.
     *
     * @return Closure(mixed, mixed): int
     */
    public static function comparator(SortDirection $direction): Closure
    {
        return static fn (mixed $a, mixed $b): int => self::compare($direction, $a, $b);
    }
}
