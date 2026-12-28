<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Closure;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * The inline HTML of a block written as Markdown.
 *
 * @internal
 */
final readonly class InlineWriter
{
    /** A line break while the text is assembled: a control character the text itself never keeps. */
    private const string BREAK = "\x02";

    /** What shows nothing at the end of a line. */
    private const string BLANK = ' '.self::BREAK;

    /** What the reader takes for a letter beside a mark: anything but a space or the punctuation of ASCII. */
    private const string LETTER = '[0-9A-Za-z\x80-\x{10FFFF}]';

    /**
     * How much of the end of the text may stay in reach of the next piece, in bytes: the text before it is not read again,
     * or a field of thousands of small elements would take a time that grows as the square of its length.
     */
    private const int REACH = 4096;

    /** The elements Markdown has a form for. */
    private const array KNOWN = ['a', 'b', 'br', 'code', 'del', 'em', 'i', 'mark', 'ruby', 's', 'strike', 'strong', 'sup'];

    /**
     * @param Closure(string): string $address
     */
    public function __construct(
        private Closure $address,
        private Simplifications $simplified,
    ) {
    }

    /**
     * The text on as many lines as it has line breaks, none starting as a block would. A line break that ends the text
     * shows nothing, and is left out: its backslash would be a character.
     *
     * @return non-empty-list<string>
     */
    public function lines(mixed $html): array
    {
        $lines = array_map($this->guarded(...), explode(self::BREAK, rtrim($this->html($html, false), self::BLANK)));
        $last = \count($lines) - 1;

        foreach ($lines as $position => $line) {
            $lines[$position] = $position < $last ? $line.'\\' : $line;
        }

        return $lines;
    }

    /**
     * The text on one line, for a heading, a title or the cell of a table: a line break becomes a space.
     */
    public function line(mixed $html, bool $cell = false): string
    {
        $text = $this->html($html, $cell);

        if (str_contains($text, self::BREAK)) {
            $this->simplified->add('inline.br');
        }

        return trim(str_replace(self::BREAK, ' ', $text), ' ');
    }

    /**
     * The text on one line that starts a block, and does not start as another would.
     */
    public function first(mixed $html): string
    {
        return $this->guarded($this->line($html));
    }

    private function guarded(string $line): string
    {
        // The mark of a highlight, `==`, starts a line as it is: an equals sign of the text is escaped before.
        return preg_replace(['/^([+:-]|=(?!=))/', '/^(\d{1,9})([.)])/', '/^(\[\^[^\]]*\]):/'], ['\\\\$1', '$1\\\\$2', '$1\\\\:'], trim($line, ' ')) ?? '';
    }

    /**
     * The text on one line, in bold.
     */
    public function strong(mixed $html): string
    {
        return $this->wrap('**', $this->line($html));
    }

    /**
     * `[text](address)`, for a block shown as a link.
     */
    public function link(string $text, string $url): string
    {
        return '['.self::escape('' === trim($text) ? $url : $text).']('.$this->destination($url).')';
    }

    /**
     * The quotes of the title are entities: `phil/markup` ends a title at the first quote, escaped or not.
     */
    public function image(string $alt, string $url, string $title): string
    {
        return '!['.self::escape($alt).']('.$this->destination($url).('' === $title ? '' : ' "'.strtr(preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $title) ?? '', ['\\' => '\\\\', '"' => '&quot;', '&' => '&amp;']).'"').')';
    }

    /**
     * A text that reads as itself: the characters of the syntax are escaped, and an address written in the text does not
     * become a link. An equals sign at an end may touch the marks of a highlight, and a colon after a bracket would make a
     * definition of link.
     */
    public static function escape(string $text): string
    {
        $text = preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $text) ?? '';
        $text = preg_replace('/[\\\\`*_\[\]<>&~{}|#]|=(?=\p{Z}*$|=)|(?<==)=|(?<=\]):|^\p{Z}*\K=/u', '\\\\$0', $text) ?? '';

        return preg_replace(['~(?<![a-z0-9])(https?):(?=//)~i', '~(?<![a-z0-9])(www)\.~i'], ['$1\\:', '$1\\.'], $text) ?? '';
    }

    /**
     * An address in the form a link takes, its spaces and angle brackets encoded.
     */
    private function destination(string $url): string
    {
        $url = strtr(($this->address)($url), [' ' => '%20', '<' => '%3C', '>' => '%3E', '|' => '%7C', '\\' => '%5C', '&' => '&amp;', "\n" => '', "\r" => '', "\t" => '']);

        return '' === $url || 1 === preg_match('/[()]/', $url) ? '<'.$url.'>' : $url;
    }

    private function html(mixed $html, bool $cell): string
    {
        if (!\is_string($html) || '' === $html) {
            return '';
        }

        $body = HTMLDocument::createEmpty()->createElement('body');
        $body->innerHTML = $html;

        return $this->children($body, $cell);
    }

    private function children(Node $node, bool $cell): string
    {
        $done = '';
        $end = '';
        $previous = null;
        $code = '';

        foreach ($node->childNodes as $child) {
            $isElement = $child instanceof Element;

            // Two codes side by side read the same as one, and their backquotes would join.
            if ($this->isCode($child) && $this->isCode($child->nextSibling)) {
                $code .= $child->textContent;

                continue;
            }

            $piece = match (true) {
                $child instanceof Text => self::escape($child->data),
                $this->isCode($child) => $this->code($child, $code.$child->textContent, $cell),
                $isElement => $this->element($child, $cell),
                default => '',
            };

            $code = '';

            if ('' !== $piece) {
                $end = $this->beside($end, $piece, $previous instanceof Element, $isElement);
                $previous = $child;
                $settled = $this->settled($end);
                $done .= substr($end, 0, $settled);
                $end = substr($end, $settled);
            }
        }

        return $done.$end;
    }

    /**
     * How many bytes of a text the next piece cannot change: what is before its last space, which no rule of beside()
     * crosses. A long text without space is cut between two characters, never after a backslash, whose number counts.
     */
    private function settled(string $text): int
    {
        $length = \strlen($text);

        if ($length <= self::REACH) {
            return 0;
        }

        $cut = (int) strrpos($text, ' ');

        if ($length - $cut <= self::REACH) {
            return $cut;
        }

        $cut = $length - self::REACH;

        while ($cut > 0 && ('\\' === $text[$cut - 1] || 0x80 === (\ord($text[$cut]) & 0xC0))) {
            --$cut;
        }

        return $cut;
    }

    private function isCode(?Node $node): bool
    {
        return $node instanceof Element && 'code' === $node->localName;
    }

    /**
     * Two pieces side by side. The same mark that ends one and starts the other is left out, `_a__b_` being no two
     * emphases: they read the same as one. A mark between a punctuation and a letter, `**Note.**Text`, or an underscore beside a
     * letter, is no mark to CommonMark: the letter is written as an entity, which reads as a punctuation there and as
     * the letter in the text, and so are the letters that only marks separate from it. The backquotes of two codes take a space between them, and an exclamation mark before a link
     * would make it an image.
     */
    private function beside(string $before, string $after, bool $afterElement, bool $isElement): string
    {
        if (1 === preg_match('/(?<!\\\\)(?:\\\\\\\\)*(([*_~=])\2*)$/', $before, $end)
            && 1 === preg_match('/^([*_~=])\1*/', $after, $start) && $start[0] === $end[1]) {
            return $this->beside(substr($before, 0, -\strlen($end[1])), substr($after, \strlen($start[0])), true, true);
        }

        if ($afterElement && 1 === preg_match('/.([*_~=])\1*$/', $before, $mark) && ('_' === $mark[1] || ctype_punct($mark[0]))) {
            $after = preg_replace_callback('/^'.self::LETTER.'(?:[*_~=]+'.self::LETTER.')*/u', $this->entities(...), $after) ?? $after;
        }

        if ($isElement && 1 === preg_match('/^([*_~=])\1*./', $after, $mark) && ('_' === $mark[1] || ctype_punct($mark[0]))) {
            $before = preg_replace_callback('/(?:'.self::LETTER.'[*_~=]+)*'.self::LETTER.'$/Du', $this->entities(...), $before) ?? $before;
        }

        if (str_starts_with($after, '`') && 1 === preg_match('/(?<!\\\\)(?:\\\\\\\\)*`$/', $before)) {
            $this->simplified->add('inline.code');

            return $before.' '.$after;
        }

        if (str_ends_with($before, '!') && str_starts_with($after, '[')) {
            $before = substr($before, 0, -1).'\\!';
        }

        // escape() sees one text at a time: an address cut by an element is whole again here.
        if (1 === preg_match('~(?<![a-z0-9])[a-z]{1,5}:?/?$~i', $before, $start) && 1 === preg_match('~^(?:https?://|www\.)~i', $start[0].$after)) {
            $after = self::entity([$after[0]]).substr($after, 1);
        }

        return $before.$after;
    }

    /**
     * @param array<array-key, string> $match
     */
    private function entities(array $match): string
    {
        return preg_replace_callback('/'.self::LETTER.'/u', self::entity(...), $match[0]) ?? '';
    }

    /**
     * @param array<array-key, string> $match
     */
    private static function entity(array $match): string
    {
        return '&#'.mb_ord($match[0], 'UTF-8').';';
    }

    private function element(Element $element, bool $cell): string
    {
        $tag = $element->localName;

        if (!\in_array($tag, self::KNOWN, true)) {
            $this->simplified->add('inline.'.$tag);
        }

        return match ($tag) {
            'strong', 'b' => $this->marked($element, '**', 'strong, b', $cell),
            'em' => $this->marked($element, $this->emphasis($element), 'em, i', $cell),
            'i' => $element->hasAttribute('data-icon') ? $this->icon() : $this->marked($element, $this->emphasis($element), 'em, i', $cell),
            's', 'strike', 'del' => $this->marked($element, '~~', 's, strike, del', $cell),
            'mark' => $this->marked($element, '==', 'mark', $cell),
            'a' => $this->anchor($element, $cell),
            'br' => self::BREAK,
            'sup' => $this->superscript($element, $cell),
            'ruby' => $this->ruby($element, $cell),
            default => $this->children($element, $cell),
        };
    }

    /**
     * An element inside another of the same mark shows nothing more, and its marks would close the first one's.
     */
    private function marked(Element $element, string $mark, string $same, bool $cell): string
    {
        $text = $this->children($element, $cell);

        return $this->isInside($element, $same) ? $text : $this->wrap($mark, $text);
    }

    /**
     * Spaces and line breaks at the ends go outside the marks, which must touch the text. A no-break space is written as
     * an entity: the reader takes the character for a letter.
     */
    private function wrap(string $mark, string $text): string
    {
        if (1 !== preg_match('/^([\p{Z}'.self::BREAK.']*)(.*[^\p{Z}'.self::BREAK.'])(.*)$/Dsu', $text, $match)) {
            return $text;
        }

        $outside = static fn (string $spaces): string => preg_replace_callback('/[^\x00-\x7F]/u', self::entity(...), $spaces) ?? '';

        return $outside($match[1]).$mark.$match[2].$mark.$outside($match[3]);
    }

    /**
     * An underscore where asterisks could join those of the emphasis: beside another element, inside one or around one.
     * An asterisk elsewhere: beside a letter, an underscore is only a character.
     */
    private function emphasis(Element $element): string
    {
        $alone = 'body' === ($element->parentElement->localName ?? '')
            && !$element->querySelector('strong, b') instanceof Element
            && !array_any([$element->previousSibling, $element->nextSibling], static fn (?Node $node): bool => $node instanceof Element && 'br' !== $node->localName);

        return $alone ? '*' : '_';
    }

    /**
     * A bracket in a code would end the link that holds it: the code is then a text.
     */
    private function code(Node $code, string $text, bool $cell): string
    {
        if (1 === preg_match('/[\[\]]/', $text) && $this->isInside($code, 'a')) {
            $this->simplified->add('inline.code');

            return self::escape($text);
        }

        $text = preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $text) ?? '';

        if ('' === trim($text)) {
            return $text;
        }

        preg_match_all('/`+/', $text, $runs);
        $fence = str_repeat('`', 1 + max([0, ...array_map(\strlen(...), $runs[0])]));
        // A backslash at the end would read as the escape of the backquote after it, to beside().
        $space = str_starts_with($text, '`') || \in_array(substr($text, -1), ['`', '\\'], true) || (str_starts_with($text, ' ') && str_ends_with($text, ' ')) ? ' ' : '';

        return $fence.$space.($cell ? str_replace('|', '\\|', $text) : $text).$space.$fence;
    }

    private function anchor(Element $element, bool $cell): string
    {
        foreach (['data-mention' => 'inline.mention', 'data-ref' => 'inline.reference'] as $attribute => $name) {
            if ($element->hasAttribute($attribute)) {
                $this->simplified->add($name);
            }
        }

        $text = $this->children($element, $cell);
        $url = $element->getAttribute('href') ?? '';
        $inner = trim($text, self::BLANK);

        if ('' === $url || '' === $inner) {
            return $text;
        }

        if (str_contains($inner, self::BREAK)) {
            $this->simplified->add('inline.br');
        }

        $start = strspn($text, self::BLANK);

        return substr($text, 0, $start).'['.str_replace(self::BREAK, ' ', $inner).']('.$this->destination($url).')'.substr($text, $start + \strlen($inner));
    }

    private function isInside(Node $node, string $selector): bool
    {
        $parent = $node->parentNode;

        return $parent instanceof Element && $parent->closest($selector) instanceof Element;
    }

    private function icon(): string
    {
        $this->simplified->add('inline.icon');

        return '';
    }

    private function superscript(Element $element, bool $cell): string
    {
        $note = $element->getAttribute('data-footnote') ?? '';

        if (1 === preg_match('/^[^\s\[\]]+$/D', $note)) {
            return '[^'.$note.']';
        }

        $this->simplified->add('inline.sup');

        return $this->children($element, $cell);
    }

    /**
     * `{base|reading}`; a ruby of several readings, or whose text holds the signs of the form, keeps its text alone. So
     * does one whose base starts as attributes do, `{abc|def}`, which the reader may apply to what is before it.
     */
    private function ruby(Element $element, bool $cell): string
    {
        $base = '';
        $readings = [];

        foreach ($element->childNodes as $child) {
            $tag = $child instanceof Element ? $child->localName : '';

            if ('rt' === $tag) {
                $readings[] = trim($child->textContent ?? '');
            } elseif ('rp' !== $tag) {
                $base .= $child->textContent ?? '';
            }
        }

        $base = trim($base);

        if (!$cell && 1 === \count($readings) && 1 === preg_match('/^(?![A-Za-z.#:])[^{}|\\\\\s]{1,100}$/u', $base) && 1 === preg_match('/^[^{}|\\\\\s]{1,100}$/u', $readings[0])) {
            return '{'.$base.'|'.$readings[0].'}';
        }

        $this->simplified->add('inline.ruby');

        return self::escape($base).([] === $readings ? '' : ' ('.self::escape(implode(' ', $readings)).')');
    }
}
