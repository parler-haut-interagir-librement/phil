<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

/**
 * What the tree of a page costs at most, as its tags are read: the elements left open, those the parser opens again, and
 * the memory and the steps they take. HtmlGuard says why.
 *
 * An end tag closes its own element only, and none where the scopes of the HTML Standard (§ 13.2.4.2) may make the
 * parser ignore it. What an element holds is closed with it only when no other tag may have closed that element before.
 *
 * @internal
 */
final class TreeCost
{
    /** The adoption agency algorithm moves a formatting element out of eight blocks at most. */
    private const int ADOPTION_ROUNDS = 8;

    private const string FORMATTING = ' a b big code em font i nobr s small strike strong tt u ';

    private const string CHILDLESS = ' area base basefont bgsound body br col embed frame head hr html image img input keygen link meta param source track wbr ';

    /** What an end tag does not close through: the scopes of the standard, with `button` and `select` for all. */
    private const string BARRIERS = ' applet button marquee object select table template ';

    /** The same in `svg` and `math`; elsewhere, elements without a meaning. */
    private const string FOREIGN_BARRIERS = ' annotation-xml desc foreignobject mi mn mo ms mtext ';

    private const string CELLS = ' caption td th ';

    private const string TABLE_PARTS = ' table tbody tfoot thead tr ';

    /** The blocks whose start tag closes an open `p`. */
    private const string BLOCKS = ' address article aside blockquote center dd details dir div dl dt fieldset figcaption figure footer h1 header hgroup li listing main menu nav ol p pre section summary ul ';

    private const string OTHER_SPECIAL = ' colgroup form frameset noscript optgroup option search ';

    /** The start tags that close a drawing, § 13.2.6.5. */
    private const string LEAVING_DRAWINGS = ' b big blockquote body br center code dd div dl dt em embed font h1 head hr i img li listing menu meta nobr ol p pre ruby s small span strike strong sub sup table tt u ul var ';

    /** The blocks another start tag may close, which the pass does not always see. */
    private const string CLOSED_BY_OTHERS = ' dd dt h1 li p ';

    /** The open elements a start tag closes when they are the last ones open. */
    private const array REPLACED = ['dd' => ' dd dt ', 'dt' => ' dd dt ', 'li' => ' li ', 'td' => ' td th ', 'th' => ' td th ', 'tr' => ' td th tr '];

    private int $steps = 0;

    /** The number given to the last element opened: a greater one is deeper. */
    private int $serial = 0;

    /** The last element opened when the parser may last have closed blocks still counted here. */
    private int $doubt = 0;

    /** The last element opened when the parser may last have closed a drawing still counted here. */
    private int $drawingDoubt = 0;

    /** @var array<int, string> the names of the open elements */
    private array $open = [];

    /** @var array<string, array<int, true>> the open elements by name */
    private array $named = [];

    /** @var array<int, true> */
    private array $special = [];

    /** @var array<int, true> */
    private array $barriers = [];

    /** @var array<int, true> */
    private array $cells = [];

    /** @var array<int, int> the cost of each active formatting element */
    private array $formatting = [];

    private int $formattingCost = 0;

    /** The attributes of the `html` and `body` tags, which the parser merges into one element. */
    private int $merged = 0;

    public function __construct(
        private readonly int $maxMemory,
        private readonly int $maxSteps,
        private int $memory,
    ) {
    }

    public function add(int $memory): void
    {
        $this->memory += $memory;
    }

    public function walk(int $steps): void
    {
        $this->steps += $steps;
    }

    public function isSpent(): bool
    {
        return $this->memory > $this->maxMemory || $this->steps > $this->maxSteps;
    }

    /**
     * Whether the parser may read tags in a `title` or a `style` found here.
     */
    public function mayHoldTagsInText(): bool
    {
        return $this->isForeign() || $this->isOpen('select') || $this->isOpen('frameset');
    }

    /**
     * @param int  $cost  the memory of the element and its attributes, taken again by each copy of a formatting element
     * @param bool $empty whether the tag ends by `/>`
     */
    public function start(string $name, int $cost, int $attributes, bool $empty): void
    {
        $name = $this->read($name);

        if ($empty && ('svg' === $name || 'math' === $name || ($this->isDrawing() && !$this->isOne($name, self::LEAVING_DRAWINGS.self::FORMATTING)))) {
            $this->memory += $cost + $this->formattingCost;

            return;
        }

        $foreign = $this->isForeign();

        // The elements the parser adds: a `tbody` and a `tr` in a table, a `colgroup` around a `col`.
        $this->memory += $cost + match ($name) {
            'table' => 2 * HtmlGuard::ELEMENT,
            'col' => HtmlGuard::ELEMENT,
            default => 0,
        };

        if ('html' === $name || 'body' === $name) {
            $this->steps += $attributes * $this->merged;
            $this->merged += $attributes;
        }

        if ('a' === $name && !$foreign) {
            $this->closeFormatting($name);
        }

        // Another start tag may close a block, whose formatting elements are opened again after it.
        $formats = $this->isOne($name, self::FORMATTING);
        $this->memory += $formats && 'nobr' !== $name && ('a' !== $name || !$foreign) ? 0 : $this->formattingCost;

        if ($foreign && $this->isOne($name, self::LEAVING_DRAWINGS)) {
            $this->drawingDoubt = $this->serial;
        }

        if (!$foreign && $this->isOne($name, self::CHILDLESS)) {
            return;
        }

        if (!$foreign && 'p' === $this->last() && $this->isOne($name, self::BLOCKS)) {
            $this->remove($this->newest($this->open));
        }

        while (!$foreign && null !== $this->last() && $this->isOne($this->last(), self::REPLACED[$name] ?? '')) {
            $this->remove($this->newest($this->open));
        }

        $this->open($name, $foreign);

        if ($formats) {
            $this->formatting[$this->serial] = $cost;
            $this->formattingCost += $cost;
        }
    }

    private function open(string $name, bool $foreign): void
    {
        if ($this->mayCloseBlocks($name)) {
            $this->doubt = $this->serial;
        }

        $this->open[++$this->serial] = $name;

        if ($foreign) {
            $this->doubt = $this->serial;
        }

        if ($this->isOpen('select') || $this->isOpen('frameset')) {
            $this->drawingDoubt = $this->serial;
        }

        $this->named[$name][$this->serial] = true;

        if ($this->isOne($name, self::BARRIERS.self::FOREIGN_BARRIERS)) {
            $this->barriers[$this->serial] = true;
        }

        if ($this->isOne($name, self::CELLS)) {
            $this->cells[$this->serial] = true;
        }

        if ($this->isOne($name, self::BARRIERS.self::FOREIGN_BARRIERS.self::CELLS.self::TABLE_PARTS.self::BLOCKS.self::OTHER_SPECIAL)) {
            $this->special[$this->serial] = true;
        }
    }

    public function close(string $name): void
    {
        $name = $this->read($name);

        if ($this->isOne($name, self::FORMATTING)) {
            $this->leaveDrawing($this->newest($this->named[$name] ?? []));
            $this->closeFormatting($name);

            return;
        }

        // A `</br>`, or a `</p>` without its element, adds one.
        $this->memory += $this->formattingCost + ('br' === $name || ('p' === $name && 'p' !== $this->last()) ? HtmlGuard::ELEMENT : 0);
        $element = $this->newest($this->named[$name] ?? []);

        if ('svg' === $name && $this->isDrawing()) {
            $this->removeFrom($element);

            return;
        }

        // Both end tags close a drawing even without their element.
        $this->leaveDrawing('br' === $name || 'p' === $name ? 1 : $element);

        if (0 === $element) {
            return;
        }

        $closes = $element >= $this->scopeOf($name);

        if ($closes && $element > $this->doubt && $this->isOne($name, self::BLOCKS) && !$this->isOne($name, self::CLOSED_BY_OTHERS)) {
            $this->removeFrom($element);

            return;
        }

        if ($element !== $this->newest($this->open)) {
            $this->doubt = $this->serial;
        }

        if ($closes) {
            $this->remove($element);
        }
    }

    /**
     * The name of an element, h1 to h6 being one for their end tags, once the parser has walked the open elements.
     */
    private function read(string $name): string
    {
        $this->steps += 1 + \count($this->open) + \count($this->formatting);

        return 1 === preg_match('/^h[1-6]\z/', $name) ? 'h1' : $name;
    }

    private function isForeign(): bool
    {
        return $this->isOpen('svg') || $this->isOpen('math');
    }

    /**
     * Whether the last tag is read in an `svg` for certain, where `<path/>` holds nothing.
     */
    private function isDrawing(): bool
    {
        return $this->newest($this->named['svg'] ?? []) > max($this->drawingDoubt, $this->newest($this->barriers));
    }

    /**
     * An end tag closes the drawing that its element holds.
     */
    private function leaveDrawing(int $element): void
    {
        if (0 < $element && $element < $this->newest($this->named['svg'] ?? [])) {
            $this->drawingDoubt = $this->serial;
        }
    }

    /**
     * Whether this start tag may close a block that holds other elements: a cell, a button, or an item left open.
     */
    private function mayCloseBlocks(string $name): bool
    {
        return match ($name) {
            'li' => $this->newest($this->named['li'] ?? []) > max($this->newest($this->named['ul'] ?? []), $this->newest($this->named['ol'] ?? [])),
            'dd', 'dt' => max($this->newest($this->named['dd'] ?? []), $this->newest($this->named['dt'] ?? [])) > $this->newest($this->named['dl'] ?? []),
            'h1' => $this->isOpen('h1'),
            default => $this->isOne($name, ' button colgroup frameset select '.self::CELLS.self::TABLE_PARTS),
        };
    }

    /**
     * Closes an element the parser holds for certain, with all it holds; its formatting elements stay active.
     */
    private function removeFrom(int $element): void
    {
        $active = [];

        while (($last = $this->newest($this->open)) >= $element) {
            if (isset($this->formatting[$last])) {
                $active[$last] = $this->open[$last];
                unset($this->open[$last]);
            } else {
                $this->remove($last);
            }
        }

        $this->open += array_reverse($active, true);
    }

    /**
     * The deepest element the end tag of this name does not close through.
     */
    private function scopeOf(string $name): int
    {
        $barrier = $this->newest($this->barriers);

        return match (true) {
            $this->isOne($name, self::TABLE_PARTS) => $barrier,
            'li' === $name => max($barrier, $this->newest($this->cells), $this->newest($this->named['ul'] ?? []), $this->newest($this->named['ol'] ?? [])),
            'form' === $name, $this->isOne($name, self::BARRIERS.self::CELLS.self::BLOCKS) => max($barrier, $this->newest($this->cells)),
            'frameset' === $name => \PHP_INT_MAX,
            // The parser ignores these ends from an element of HTML, such as a formatting element opened again.
            $this->isOne($name, self::FOREIGN_BARRIERS) => [] === $this->formatting ? $this->newest($this->open) : \PHP_INT_MAX,
            default => $this->newest($this->special),
        };
    }

    /**
     * Closes the last formatting element of this name, by the adoption agency algorithm.
     */
    private function closeFormatting(string $name): void
    {
        $element = $this->newest($this->named[$name] ?? []);

        if ($element !== $this->newest($this->open)) {
            $this->memory += $this->formattingCost;
        }

        if (0 === $element) {
            return;
        }

        $inside = \count(array_filter(array_keys(\array_slice($this->special, -self::ADOPTION_ROUNDS, preserve_keys: true)), static fn (int $special): bool => $special > $element));

        // Each round copies the element and up to three others.
        $this->memory += $inside * $this->formattingCost;

        if ($inside < self::ADOPTION_ROUNDS && $element > max($this->newest($this->barriers), $this->newest($this->cells))) {
            $this->remove($element);
        }
    }

    private function remove(int $element): void
    {
        $this->formattingCost -= $this->formatting[$element] ?? 0;
        unset($this->named[$this->open[$element]][$element], $this->open[$element], $this->special[$element], $this->barriers[$element], $this->cells[$element], $this->formatting[$element]);
    }

    private function last(): ?string
    {
        return array_last($this->open);
    }

    /**
     * @param array<int, mixed> $elements
     *
     * @return int its number, 0 for none
     */
    private function newest(array $elements): int
    {
        return array_key_last($elements) ?? 0;
    }

    private function isOne(string $name, string $names): bool
    {
        return str_contains($names, ' '.$name.' ');
    }

    private function isOpen(string $name): bool
    {
        return [] !== ($this->named[$name] ?? []);
    }
}
