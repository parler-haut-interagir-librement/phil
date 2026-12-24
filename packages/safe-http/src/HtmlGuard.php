<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

/**
 * Says whether the page of another site can be given to the HTML5 parser of PHP, before any tree is built.
 *
 * The size of a page does not bound its tree. The parser opens again, in each new block, the formatting elements left
 * open (`a`, `b`, `font`…) with their attributes: 9 KiB can ask for 180 MiB, and running out of memory kills the
 * process, where no exception is caught. It also walks its stack of open elements at most tags, and compares each
 * attribute of a tag with those before it: 1 MiB can take minutes.
 *
 * One pass over the tags counts what the tree would cost at most, and stops as soon as a budget is spent. An end tag
 * closes its own element only, and none where the scopes of the HTML Standard (§ 13.2.4.2) may make the parser ignore
 * it: a sloppy page counts more than it costs, never less. A page whose tags depend on what the pass cannot know is
 * refused: a NUL or escape byte (UTF-16, ISO-2022-JP), or markup in a CDATA section, or in a `style`, a `title` or
 * another text element inside `svg`, `math` or `select`.
 */
final readonly class HtmlGuard
{
    /** The most memory the tree may take by default, in bytes, as estimated. */
    public const int MAX_MEMORY = 64 * 1024 * 1024;

    /** The most open elements and attributes the parser may walk by default, over the whole page. */
    public const int MAX_STEPS = 50_000_000;

    /** The most an element, a text, then an attribute takes in the tree, as measured on PHP 8.5. */
    public const int ELEMENT = 600;

    private const int TEXT = 480;

    private const int ATTRIBUTE = 330;

    private const string SPACES = " \t\n\f\r";

    private const string TEXT_ONLY = ' iframe noembed noframes plaintext script style textarea title xmp ';

    private function __construct(
        private string $html,
        private TreeCost $cost,
    ) {
    }

    /**
     * Whether the tree of the page stays within the budgets.
     *
     * @param positive-int $maxMemory less than what the process has left
     * @param positive-int $maxSteps
     */
    public static function accepts(string $html, int $maxMemory = self::MAX_MEMORY, int $maxSteps = self::MAX_STEPS): bool
    {
        return \strlen($html) === strcspn($html, "\0\x1B") && new self($html, new TreeCost($maxMemory, $maxSteps, \strlen($html)))->isAffordable();
    }

    private function isAffordable(): bool
    {
        $position = 0;
        $length = \strlen($this->html);

        while ($position < $length) {
            $tag = strpos($this->html, '<', $position);

            if ($tag !== $position) {
                $this->cost->add(self::TEXT);
            }

            if (false === $tag) {
                break;
            }

            $next = $this->read($tag);

            if (null === $next || $this->cost->isSpent()) {
                return false;
            }

            $position = $next;
        }

        return !$this->cost->isSpent();
    }

    /**
     * Reads what starts at a `<`: the position after it, the end of the page when it never ends, null to refuse.
     */
    private function read(int $start): ?int
    {
        if (1 === preg_match('~\G<(/?)([a-z][^ \t\n\f\r/>]*+)~i', $this->html, $match, 0, $start)) {
            return $this->readTag($start, strtolower($match[2]), '/' === $match[1], $start + \strlen($match[0]));
        }

        $this->cost->add(self::ELEMENT);

        if (1 === preg_match('~\G<!\[CDATA\[~', $this->html, $match, 0, $start)) {
            return $this->afterText($start + \strlen($match[0]), $this->find(']]>', $start), true);
        }

        if (1 === preg_match('~\G<!--(?:-?>)?~', $this->html, $match, 0, $start)) {
            $position = $start + \strlen($match[0]);

            return str_ends_with($match[0], '>') ? $position : $this->after('~--!?>~', $position);
        }

        return 1 === preg_match('~\G<[!?/]~', $this->html, $match, 0, $start) ? $this->find('>', $start) + 1 : $start + 1;
    }

    private function readTag(int $start, string $name, bool $closes, int $position): ?int
    {
        $attributes = 0;
        $empty = $this->endsEmpty($position);
        $position += strspn($this->html, self::SPACES.'/', $position);

        while ('>' !== ($this->html[$position] ?? '>')) {
            // The steps of the comparison of each attribute with those before it.
            $this->cost->walk($attributes++);

            $position += 1 + strcspn($this->html, self::SPACES.'/>=', $position + 1);
            $position = $this->afterValue($position);
            $empty = $this->endsEmpty($position);
            $position += strspn($this->html, self::SPACES.'/', $position);
        }

        if (!isset($this->html[$position])) {
            return \strlen($this->html);
        }

        ++$position;

        if ($closes) {
            $this->cost->close($name);

            return $position;
        }

        $this->cost->start($name, self::ELEMENT + $attributes * self::ATTRIBUTE + $position - $start, $attributes, $empty);

        return str_contains(self::TEXT_ONLY, ' '.$name.' ') ? $this->afterText($position, $this->endOfText($name, $position), $this->cost->mayHoldTagsInText()) : $position;
    }

    /**
     * Whether the tag ends here by `/>`: the slash of `<path d=a/>`, already read, belongs to the value.
     */
    private function endsEmpty(int $position): bool
    {
        return 1 === preg_match('~\G(?=[ \t\n\f\r/])[ \t\n\f\r/]*+(?<=/)>~', $this->html, $match, 0, $position);
    }

    private function afterValue(int $position): int
    {
        $equals = $position + strspn($this->html, self::SPACES, $position);

        if ('=' !== ($this->html[$equals] ?? '')) {
            return $position;
        }

        $value = $equals + 1 + strspn($this->html, self::SPACES, $equals + 1);
        $quote = $this->html[$value] ?? '';

        return '"' === $quote || "'" === $quote ? $this->find($quote, $value + 1) + 1 : $value + strcspn($this->html, self::SPACES.'>', $value);
    }

    /**
     * After an element or a section that holds text only, unless the parser may read tags there.
     */
    private function afterText(int $start, int $end, bool $mayHoldTags): ?int
    {
        $this->cost->add(self::TEXT);

        return $mayHoldTags && $start + strcspn($this->html, '<', $start) < $end ? null : $end;
    }

    private function endOfText(string $name, int $position): int
    {
        if ('plaintext' === $name) {
            return \strlen($this->html);
        }

        if ('script' !== $name) {
            return $this->before('~</'.$name.'[ \t\n\f\r/>]~i', $position);
        }

        // A script opened inside a comment of a script ends inside it, § 13.2.5.15 to 13.2.5.31.
        while (1 === preg_match('~<!--|</script[ \t\n\f\r/>]~i', $this->html, $match, \PREG_OFFSET_CAPTURE, $position)) {
            $position = $match[0][1];
            $nested = false;

            while (1 === preg_match('~-->|</?script[ \t\n\f\r/>]~i', $this->html, $match, \PREG_OFFSET_CAPTURE, $position)) {
                $position = $match[0][1] + \strlen($match[0][0]);

                if ('-->' === $match[0][0]) {
                    continue 2;
                }

                $closes = str_starts_with($match[0][0], '</');

                if ($closes && !$nested) {
                    return $match[0][1];
                }

                $nested = !$closes;
            }

            break;
        }

        return \strlen($this->html);
    }

    private function find(string $text, int $position): int
    {
        $found = strpos($this->html, $text, min($position, \strlen($this->html)));

        return false === $found ? \strlen($this->html) : $found;
    }

    private function before(string $pattern, int $position): int
    {
        return 1 === preg_match($pattern, $this->html, $match, \PREG_OFFSET_CAPTURE, $position) ? $match[0][1] : \strlen($this->html);
    }

    private function after(string $pattern, int $position): int
    {
        return 1 === preg_match($pattern, $this->html, $match, \PREG_OFFSET_CAPTURE, $position) ? $match[0][1] + \strlen($match[0][0]) : \strlen($this->html);
    }
}
