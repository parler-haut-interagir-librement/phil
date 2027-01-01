<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Infrastructure\Twig;

use Countable;
use IteratorIterator;
use LimitIterator;
use Override;
use Stringable;
use Traversable;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\CoreExtension;
use Twig\Markup;
use Twig\TwigFilter;

/**
 * What one source of a template may spend, checked while it renders, so that a template exhausts neither the memory nor
 * the time of the worker before its output is measured: each value a concatenation, a filter or an output produces holds
 * at most a mebibyte, all of them together at most 16, or more when larger bodies are allowed, and loops walk at most
 * 100 000 items in all.
 * `replace`, `join`, `format` and `number_format` measure their result before building it, since one call can multiply
 * its input.
 *
 * `RenderBudgetVisitor` wraps the template's expressions in these checks when it compiles; `start()` opens the budget.
 */
final class RenderBudget extends AbstractExtension
{
    public const int MAX_VALUE_BYTES = 1_048_576;

    public const int MAX_SPENT_BYTES = 16_777_216;

    public const int MAX_ITERATIONS = 100_000;

    /** The decimals `number_format` writes at most, each one a byte of its result whatever the number. */
    public const int MAX_DECIMALS = 100;

    /** The width and the precision `format` pads to at most. */
    public const int MAX_PADDING = 1_000;

    /** What an item of an array costs: the size of a value in PHP. */
    private const int ITEM_BYTES = 16;

    /** The digits of the largest float written in full, with its sign and its point. */
    private const int NUMBER_BYTES = 320;

    private int $spent = 0;

    private int $iterations = 0;

    public function __construct(
        private readonly int $maxValueBytes = self::MAX_VALUE_BYTES,
        private readonly int $maxSpentBytes = self::MAX_SPENT_BYTES,
    ) {
    }

    /**
     * The budget of an environment whose bodies hold at most `$maxBytes`: a body is a value, written and escaped.
     */
    public static function forBodiesOf(int $maxBytes): self
    {
        return new self(max(self::MAX_VALUE_BYTES, $maxBytes), max(self::MAX_SPENT_BYTES, 4 * $maxBytes));
    }

    public function start(): void
    {
        $this->spent = 0;
        $this->iterations = 0;
    }

    /**
     * @throws RuntimeError when the value, or all the values produced so far, are too long
     */
    public function charge(mixed $value): mixed
    {
        $bytes = $this->bytes($value);
        $this->refuseLongerThanAValue($bytes);
        $this->spent += $bytes;

        if ($this->spent > $this->maxSpentBytes) {
            throw new RuntimeError(\sprintf('A template produces at most %d bytes in all.', $this->maxSpentBytes));
        }

        return $value;
    }

    /**
     * The sequence of a loop, counted; a traversable that cannot count is read into a list, at most up to the budget.
     *
     * @throws RuntimeError when the loops of the render walk too many items
     */
    public function iterate(mixed $sequence): mixed
    {
        if ($sequence instanceof Traversable && !$sequence instanceof Countable) {
            $sequence = iterator_to_array(new LimitIterator(new IteratorIterator($sequence), 0, self::MAX_ITERATIONS - $this->iterations + 1));
        }

        if (is_countable($sequence)) {
            $this->iterations += \count($sequence);
        }

        if ($this->iterations > self::MAX_ITERATIONS) {
            throw new RuntimeError(\sprintf('The loops of a template walk at most %d items.', self::MAX_ITERATIONS));
        }

        return $sequence;
    }

    /**
     * Twig's `replace`, refused before `strtr()` runs when its result could exceed a value's budget.
     *
     * @throws RuntimeError when the result could be too long, or a value cannot be written as text
     */
    public function replace(mixed $subject, mixed $from): string
    {
        if (!is_iterable($from)) {
            throw new RuntimeError(\sprintf('The "replace" filter expects a sequence or a mapping, got "%s".', get_debug_type($from)));
        }

        $text = $this->text($subject);
        $pairs = [];
        $bound = \strlen($text);

        // Each search string matches at most as often as `substr_count()` finds it, and grows the text by at most the
        // length its replacement adds. `strtr()` ignores an empty one.
        foreach ($from as $search => $replacement) {
            $search = $this->text($search);

            if ('' !== $search) {
                $pairs[$search] = $this->text($replacement);
                $bound += substr_count($text, $search) * max(0, \strlen($pairs[$search]) - \strlen($search));
            }
        }

        $this->refuseLongerThanAValue($bound);

        return strtr($text, $pairs);
    }

    /**
     * Twig's `join`, refused before `implode()` runs when its result could exceed a value's budget.
     *
     * @throws RuntimeError when the result could be too long, or a value cannot be written as text
     */
    public function join(mixed $value, mixed $glue = '', mixed $and = null): string
    {
        $items = array_map($this->text(...), match (true) {
            $value instanceof Traversable => iterator_to_array($value, false),
            \is_array($value) => $value,
            default => [$value],
        });
        $glue = $this->text($glue);
        $and = null === $and ? $glue : $this->text($and);
        $this->refuseLongerThanAValue(array_sum(array_map(strlen(...), $items)) + (\count($items) - 1) * max(\strlen($glue), \strlen($and)));
        $last = array_pop($items);

        return ([] === $items ? '' : implode($glue, $items).$and).$last;
    }

    /**
     * Twig's `format`, refused before `sprintf()` runs when its result could exceed a value's budget: each conversion
     * writes at most its padding, a number in full or the longest value given.
     *
     * @throws RuntimeError when the result could be too long, a padding is too wide or taken from a value, or a value
     *                      cannot be written as text
     */
    public function format(mixed $format, mixed ...$values): string
    {
        $format = $this->text($format);
        $values = array_map($this->text(...), array_values($values));
        $longest = max([self::NUMBER_BYTES, ...array_map(strlen(...), $values)]);
        $bound = \strlen($format);
        preg_match_all("/%%(*SKIP)(*FAIL)|%(?:\\d+\\$)?(?:[-+ 0]|'.)*(\\*|\\d*)(?:\\.(\\*|\\d*))?/s", $format, $conversions, \PREG_SET_ORDER);

        foreach ($conversions as $conversion) {
            $width = $conversion[1];
            $precision = $conversion[2] ?? '';

            if ('*' === $width || '*' === $precision || max((float) $width, (float) $precision) > self::MAX_PADDING) {
                throw new RuntimeError(\sprintf('The "format" filter pads to at most %d characters, written in the format.', self::MAX_PADDING));
            }

            $bound += $longest + (int) $width + (int) $precision;
        }

        $this->refuseLongerThanAValue($bound);

        return \sprintf($format, ...$values);
    }

    /**
     * Twig's `number_format`, whose arguments keep Twig's names since a template may write them, refused before it runs
     * when its result could exceed a value's budget.
     *
     * @throws RuntimeError when too many decimals are asked, the result could be too long, or a value cannot be written as text
     */
    public function formatNumber(Environment $environment, mixed $number, mixed $decimal = null, mixed $decimalPoint = null, mixed $thousandSep = null): string
    {
        $number = (float) $this->text($number);
        $decimals = null === $decimal ? null : (float) $this->text($decimal);

        if ($decimals > self::MAX_DECIMALS) {
            throw new RuntimeError(\sprintf('The "number_format" filter writes at most %d decimals.', self::MAX_DECIMALS));
        }

        $point = null === $decimalPoint ? null : $this->text($decimalPoint);
        $separator = null === $thousandSep ? null : $this->text($thousandSep);
        $digits = \strlen(number_format(abs($number), 0, '', ''));
        $this->refuseLongerThanAValue($digits + (int) max(0, $decimals) + \strlen((string) $point) + intdiv($digits - 1, 3) * \strlen((string) $separator));

        // PHP refuses to cast a float past the integers: a lower bound changes nothing an email could show.
        return $environment->getExtension(CoreExtension::class)->formatNumber($number, null === $decimals ? null : (int) max(-self::MAX_DECIMALS, $decimals), $point, $separator);
    }

    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('replace', $this->replace(...)),
            new TwigFilter('join', $this->join(...)),
            new TwigFilter('format', $this->format(...)),
            new TwigFilter('number_format', $this->formatNumber(...), ['needs_environment' => true]),
        ];
    }

    #[Override]
    public function getNodeVisitors(): array
    {
        return [new RenderBudgetVisitor()];
    }

    /**
     * The bytes of a text, a number, a `Markup` or the items of an array; an object is never cast here, where the
     * sandbox does not check it.
     */
    private function bytes(mixed $value): int
    {
        return match (true) {
            \is_array($value) => \count($value) * self::ITEM_BYTES,
            \is_scalar($value), $value instanceof Markup => \strlen((string) $value),
            default => 0,
        };
    }

    /**
     * A value as `strtr()`, `implode()`, `sprintf()` and `number_format()` read it.
     *
     * @throws RuntimeError when it is an object that cannot be written
     */
    private function text(mixed $value): string
    {
        if (null === $value || \is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        throw new RuntimeError(\sprintf('A value of type "%s" cannot be written as text.', get_debug_type($value)));
    }

    private function refuseLongerThanAValue(int $bytes): void
    {
        if ($bytes > $this->maxValueBytes) {
            throw new RuntimeError(\sprintf('A value of a template holds at most %d bytes.', $this->maxValueBytes));
        }
    }
}
