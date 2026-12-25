<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Content;

use Countable;
use InvalidArgumentException;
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
 * What one render of a sandboxed template may spend, checked while it runs, so that a template exhausts neither the
 * memory nor the time of the worker before its output is measured: each string a concatenation, a filter or an output
 * produces holds at most a megabyte, all of them together at most 16 megabytes, and loops walk at most 10 000 items in
 * all, by default. `replace`, `join` and `number_format` measure their result before building it, since one call can
 * multiply its input.
 *
 * `RenderBudgetVisitor` wraps the template's expressions in these checks when it compiles; `start()` opens the budget
 * of each render.
 */
final class RenderBudget extends AbstractExtension
{
    /** The default budgets, which `phil_newsletter.render_budget` replaces. */
    public const int MAX_VALUE_BYTES = 1_048_576;

    public const int MAX_SPENT_BYTES = 16_777_216;

    public const int MAX_ITERATIONS = 10_000;

    /** The decimals `number_format` writes at most, each one a byte of its result whatever the number. */
    public const int MAX_DECIMALS = 100;

    private int $spent = 0;

    private int $iterations = 0;

    /**
     * @throws InvalidArgumentException when a budget is below one
     */
    public function __construct(
        private readonly int $maxValueBytes = self::MAX_VALUE_BYTES,
        private readonly int $maxSpentBytes = self::MAX_SPENT_BYTES,
        private readonly int $maxIterations = self::MAX_ITERATIONS,
    ) {
        if (min($maxValueBytes, $maxSpentBytes, $maxIterations) < 1) {
            throw new InvalidArgumentException('Each budget of a render is one at least.');
        }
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
        $this->spend($this->bytes($value));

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
            $sequence = iterator_to_array(new LimitIterator(new IteratorIterator($sequence), 0, $this->maxIterations - $this->iterations + 1));
        }

        if (\is_array($sequence) || ($sequence instanceof Traversable && $sequence instanceof Countable)) {
            $this->iterations += \count($sequence);
        }

        if ($this->iterations > $this->maxIterations) {
            throw new RuntimeError(\sprintf('The loops of a template walk at most %d items.', $this->maxIterations));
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
        $this->refuseLongerThanAValue(\strlen((string) $point) + intdiv(\strlen(number_format(abs($number), 0, '', '')) - 1, 3) * \strlen((string) $separator));

        // PHP refuses to cast a float past the integers: a lower bound changes nothing a message could show.
        return $environment->getExtension(CoreExtension::class)->formatNumber($number, null === $decimals ? null : (int) max(-self::MAX_DECIMALS, $decimals), $point, $separator);
    }

    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('replace', $this->replace(...)),
            new TwigFilter('join', $this->join(...)),
            new TwigFilter('number_format', $this->formatNumber(...), ['needs_environment' => true]),
        ];
    }

    #[Override]
    public function getNodeVisitors(): array
    {
        return [new RangeRefusal(), new RenderBudgetVisitor()];
    }

    /**
     * The bytes of a string, a number or a `Markup`; an object is never cast here, where the sandbox does not check it.
     */
    private function bytes(mixed $value): int
    {
        return \is_scalar($value) || $value instanceof Markup ? \strlen((string) $value) : 0;
    }

    /**
     * A value as `strtr()`, `implode()` and `number_format()` read it.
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

    private function spend(int $bytes): void
    {
        $this->refuseLongerThanAValue($bytes);
        $this->spent += $bytes;

        if ($this->spent > $this->maxSpentBytes) {
            throw new RuntimeError(\sprintf('A template produces at most %d bytes in all.', $this->maxSpentBytes));
        }
    }

    private function refuseLongerThanAValue(int $bytes): void
    {
        if ($bytes > $this->maxValueBytes) {
            throw new RuntimeError(\sprintf('A value of a template holds at most %d bytes.', $this->maxValueBytes));
        }
    }
}
