<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\WordKind;

/**
 * Reads the words of a text as the parts of a date, or of the two sides of an interval; a word that fits nowhere
 * stops the reading.
 *
 * @internal
 */
final class Parser
{
    /**
     * @param list<Token> $tokens
     */
    public static function parse(array $tokens): Phrase
    {
        $interval = self::split($tokens);

        if (null === $interval) {
            return new Phrase(self::expression($tokens), null, false);
        }

        [$prefix, $first, $second, $separator] = $interval;

        if ([] === $first || [] === $second) {
            throw new UnreadableDate(Problem::Misplaced, $separator->text);
        }

        $prefix = self::expression($prefix);
        $start = self::expression($first);
        $start->absorb($prefix, $separator);

        $end = self::expression($second);
        $endSharesDay = !$end->hasDay();
        $end->absorb($prefix, $separator);

        // The end needs no day of the start's: it is placed after the start, "samedi de 13 h à 17 h".
        if (!$start->hasDate() && $end->hasDay()) {
            $start->borrowDay($end);
        } else {
            $start->completeFrom($end);
        }

        return new Phrase($start, $end, $endSharesDay);
    }

    /**
     * The words before an interval, its first side, its second side and the word between them: "samedi", "13 h",
     * "17 h" and "à" in "samedi de 13 h à 17 h"; null for a text without an interval.
     *
     * @param list<Token> $tokens
     *
     * @return array{list<Token>, list<Token>, list<Token>, Token}|null
     */
    private static function split(array $tokens): ?array
    {
        $open = null;

        foreach ($tokens as $close => $token) {
            if (null === $open) {
                $open = WordKind::Opener === $token->word->kind ? $close : null;
            } elseif (WordKind::Closer === $token->word->kind || (WordKind::At === $token->word->kind && 1 === $tokens[$open]->word->value)) {
                return [
                    \array_slice($tokens, 0, $open),
                    \array_slice($tokens, $open + 1, $close - $open - 1),
                    \array_slice($tokens, $close + 1),
                    $token,
                ];
            }
        }

        foreach ($tokens as $separator => $token) {
            if ($token->word->separatesAlone()) {
                return [[], \array_slice($tokens, 0, $separator), \array_slice($tokens, $separator + 1), $token];
            }
        }

        return null;
    }

    /**
     * @param list<Token> $tokens
     */
    private static function expression(array $tokens): Expression
    {
        $tokens = array_values(array_filter($tokens, static fn (Token $token): bool => WordKind::Filler !== $token->word->kind
            && WordKind::Opener !== $token->word->kind && !$token->word->isFillerAlone()));
        $expression = new Expression();
        $count = \count($tokens);

        for ($i = 0; $i < $count; ++$i) {
            $i += self::word($expression, $tokens, $i);
        }

        return $expression;
    }

    /**
     * Reads the word at $i, and the words after it that it takes.
     *
     * @param list<Token> $tokens
     *
     * @return int the tokens read after the word
     */
    private static function word(Expression $expression, array $tokens, int $i): int
    {
        $token = $tokens[$i];
        $word = $token->word;
        $next = $tokens[$i + 1] ?? null;

        return match ($word->kind) {
            WordKind::Date => self::date($expression, $token),
            WordKind::DayOffset => self::dayOffset($expression, $word->value, $token),
            WordKind::Now => self::now($expression, $token),
            WordKind::Time => self::time($expression, $word->value, $token),
            WordKind::In, WordKind::AgoBefore => self::amount($expression, $tokens, $i),
            WordKind::Number => self::number($expression, $tokens, $i),
            WordKind::Ordinal => self::day($expression, $word->value, $token),
            WordKind::Month => self::month($expression, $token),
            WordKind::Weekday => self::weekday($expression, $token, self::relation($next)),
            WordKind::Next, WordKind::Last, WordKind::This => self::relationBefore($expression, $token, $next),
            WordKind::Unit => self::period($expression, $token, self::relation($next)),
            WordKind::PartOfDay => self::partOfDay($expression, $token),
            WordKind::Season => self::season($expression, $token),
            WordKind::Early, WordKind::Mid, WordKind::Late => self::monthPart($expression, $token, $next),
            WordKind::WeekOf => self::weekOf($expression, $token),
            WordKind::At => WordKind::Number === $next?->word->kind && !self::isYear($next) ? self::hour($expression, $next) + 1 : 0,
            default => throw new UnreadableDate(Problem::Misplaced, $token->text),
        };
    }

    private static function date(Expression $expression, Token $token): int
    {
        Expression::free($expression->date, $token);
        $expression->date = $token->word->value;

        return 0;
    }

    private static function dayOffset(Expression $expression, int $days, Token $token): int
    {
        Expression::free($expression->dayOffset, $token);
        $expression->dayOffset = $days;

        return 0;
    }

    private static function now(Expression $expression, Token $token): int
    {
        Expression::free($expression->now, $token);
        $expression->now = true;

        return 0;
    }

    /**
     * "in 3 days", "il y a 3 jours"; "in" before anything else means nothing, "in March".
     *
     * @param list<Token> $tokens
     */
    private static function amount(Expression $expression, array $tokens, int $i): int
    {
        $token = $tokens[$i];
        $number = $tokens[$i + 1] ?? null;
        $unit = $tokens[$i + 2] ?? null;

        if (WordKind::Number === $number?->word->kind && WordKind::Unit === $unit?->word->kind) {
            self::offset($expression, WordKind::In === $token->word->kind ? $number->word->value : -$number->word->value, $unit);

            return 2;
        }

        if (WordKind::AgoBefore === $token->word->kind) {
            throw new UnreadableDate(Problem::Misplaced, $token->text);
        }

        return 0;
    }

    /**
     * @param int|null $relation the relation after the weekday, "jeudi prochain"
     */
    private static function weekday(Expression $expression, Token $token, ?int $relation): int
    {
        Expression::free($expression->weekday, $token);
        $expression->weekday = $token->word->value;
        $expression->weekdayRelation = $relation;

        return null === $relation ? 0 : 1;
    }

    private static function partOfDay(Expression $expression, Token $token): int
    {
        Expression::free($expression->partOfDay, $token);
        $expression->partOfDay = [$token->word->value, $token->word->until];

        return 0;
    }

    private static function season(Expression $expression, Token $token): int
    {
        Expression::free($expression->season, $token);
        $expression->season = $token->word->season;

        return 0;
    }

    private static function monthPart(Expression $expression, Token $token, ?Token $next): int
    {
        if (WordKind::Month !== $next?->word->kind) {
            throw new UnreadableDate(Problem::Misplaced, $token->text);
        }

        Expression::free($expression->monthPart, $token);
        $expression->monthPart = $token->word->kind;

        return 0;
    }

    private static function weekOf(Expression $expression, Token $token): int
    {
        Expression::free($expression->weekOf, $token);
        $expression->weekOf = true;

        return 0;
    }

    /**
     * A number: an amount before "ago", an hour before "heures" or "o'clock", a day before a month, a year, or a day
     * of the month.
     *
     * @param list<Token> $tokens
     *
     * @return int the tokens read after the number
     */
    private static function number(Expression $expression, array $tokens, int $i): int
    {
        $token = $tokens[$i];
        $number = $token->word->value;
        $next = $tokens[$i + 1] ?? null;

        if (WordKind::Unit === $next?->word->kind) {
            if (WordKind::Ago === ($tokens[$i + 2] ?? null)?->word->kind) {
                self::offset($expression, -$number, $next);

                return 2;
            }

            if (Unit::Hour !== $next->word->unit) {
                throw new UnreadableDate(Problem::Misplaced, $next->text);
            }

            return self::hour($expression, $token) + 1;
        }

        return self::isYear($token) ? self::year($expression, $token) : self::day($expression, $number, $token);
    }

    private static function month(Expression $expression, Token $token): int
    {
        Expression::free($expression->month, $token);
        $expression->month = $token->word->value;

        return 0;
    }

    /**
     * Whether a number is a year rather than a day, an hour or an amount: "2027", not "14".
     */
    private static function isYear(Token $token): bool
    {
        return $token->word->value >= 1000;
    }

    private static function year(Expression $expression, Token $token): int
    {
        if ($token->word->value > 9999) {
            throw new UnreadableDate(Problem::OutOfRange, $token->text);
        }

        Expression::free($expression->year, $token);
        $expression->year = $token->word->value;

        return 0;
    }

    private static function day(Expression $expression, int $day, Token $token): int
    {
        if ($day < 1 || $day > 31) {
            throw new UnreadableDate(Problem::NoSuchDate, $token->text);
        }

        Expression::free($expression->day, $token);
        $expression->day = $day;

        return 0;
    }

    /**
     * A number read as a whole hour: "à 19", "19 heures".
     */
    private static function hour(Expression $expression, Token $token): int
    {
        if ($token->word->value > 23) {
            throw new UnreadableDate(Problem::NoSuchTime, $token->text);
        }

        return self::time($expression, $token->word->value * 60, $token);
    }

    private static function time(Expression $expression, int $minutes, Token $token): int
    {
        Expression::free($expression->time, $token);
        $expression->time = $minutes;

        return 0;
    }

    private static function offset(Expression $expression, int $amount, Token $unit): void
    {
        $kind = $unit->word->unit;

        if (!$kind instanceof Unit || Unit::Weekend === $kind) {
            throw new UnreadableDate(Problem::Misplaced, $unit->text);
        }

        Expression::free($expression->offset, $unit);
        $expression->offset = [$amount, $kind];
    }

    /**
     * "next", "last" or "this" after the word it qualifies, as French places "prochain"; null when the next word is
     * none of them.
     */
    private static function relation(?Token $next): ?int
    {
        return match ($next?->word->kind) {
            WordKind::Next => 1,
            WordKind::Last => -1,
            WordKind::This => 0,
            default => null,
        };
    }

    /**
     * "next", "last" or "this" before the word it qualifies, as English places "next".
     *
     * @return int the tokens read after the relation
     */
    private static function relationBefore(Expression $expression, Token $token, ?Token $next): int
    {
        $relation = self::relation($token);

        switch ($next?->word->kind) {
            case WordKind::Weekday:
                self::weekday($expression, $next, $relation);

                return 1;
            case WordKind::Unit:
                self::period($expression, $next, $relation);

                return 1;
            case WordKind::PartOfDay:
                // "this morning" is today's, even past.
                if (0 === $relation) {
                    Expression::free($expression->dayOffset, $token);
                    $expression->dayOffset = 0;

                    return 0;
                }
        }

        throw new UnreadableDate(Problem::Misplaced, $token->text);
    }

    /**
     * @param int|null $relation the relation after the unit, "la semaine prochaine", or before it, "next week"
     *
     * @return int 1 when the relation follows the unit and was read
     */
    private static function period(Expression $expression, Token $token, ?int $relation): int
    {
        $read = null === $relation ? 0 : 1;

        $unit = $token->word->unit;

        if (null === $relation && Unit::Weekend === $unit) {
            $relation = 0;
        }

        if (null === $relation || !\in_array($unit, [Unit::Week, Unit::Weekend, Unit::Month, Unit::Year], true)) {
            throw new UnreadableDate(Problem::Misplaced, $token->text);
        }

        Expression::free($expression->period, $token);
        $expression->period = $unit;
        $expression->periodRelation = $relation;

        return $read;
    }
}
