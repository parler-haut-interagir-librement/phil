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

    /** What the reader takes for a letter beside a mark: anything but a space or the punctuation of ASCII. */
    private const string LETTER = '[0-9A-Za-z\x80-\x{10FFFF}]';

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
        $lines = array_map(self::guarded(...), explode(self::BREAK, rtrim($this->html($html, false), ' '.self::BREAK)));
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
        return self::guarded($this->line($html));
    }

    private static function guarded(string $line): string
    {
        return preg_replace(['/^([+:=-])/', '/^(\d{1,9})([.)])/', '/^(\[\^[^\]]*\]):/'], ['\\\\$1', '$1\\\\$2', '$1\\\\:'], trim($line, ' ')) ?? '';
    }

    /**
     * The text on one line, in bold.
     */
    public function strong(mixed $html): string
    {
        return self::wrap('**', $this->line($html));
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
     * become a link. An equals sign at an end may touch the marks of a highlight.
     */
    public static function escape(string $text): string
    {
        $text = preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $text) ?? '';
        $text = preg_replace('/[\\\\`*_\[\]<>&~{}|#]|=(?==|$)|(?<==|^)=/', '\\\\$0', $text) ?? '';

        return preg_replace(['~\b(https?):(?=//)~i', '~\b(www)\.~i'], ['$1\\:', '$1\\.'], $text) ?? '';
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

        if (!str_contains($html, '<') && !str_contains($html, '&')) {
            return self::escape($html);
        }

        $body = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', \LIBXML_NOERROR, 'UTF-8')->body;

        return null === $body ? '' : $this->children($body, $cell);
    }

    private function children(Node $node, bool $cell): string
    {
        $text = '';
        $afterElement = false;

        foreach ($node->childNodes as $child) {
            $isElement = $child instanceof Element;
            $piece = match (true) {
                $child instanceof Text => self::escape($child->data),
                $isElement => $this->element($child, $cell),
                default => '',
            };

            if ('' !== $piece) {
                $text = self::beside($text, $piece, $afterElement, $isElement);
                $afterElement = $isElement;
            }
        }

        return $text;
    }

    /**
     * Two pieces side by side. A mark between a punctuation and a letter, `**Note.**Text`, or an underscore beside a
     * letter, is no mark to CommonMark: the letter is written as an entity, which reads as a punctuation there and as
     * the letter in the text. An exclamation mark before a link would make it an image.
     */
    private static function beside(string $before, string $after, bool $afterElement, bool $isElement): string
    {
        if ($afterElement && 1 === preg_match('/(.)([*_~=])\2*$/Ds', $before, $mark) && ('_' === $mark[2] || ctype_punct($mark[1]))) {
            $after = preg_replace_callback('/^'.self::LETTER.'/u', self::entity(...), $after) ?? $after;
        }

        if ($isElement && 1 === preg_match('/^([*_~=])\1*(.)/s', $after, $mark) && ('_' === $mark[1] || ctype_punct($mark[2]))) {
            $before = preg_replace_callback('/'.self::LETTER.'$/Du', self::entity(...), $before) ?? $before;
        }

        if (str_ends_with($before, '!') && str_starts_with($after, '[')) {
            $before = substr($before, 0, -1).'\\!';
        }

        return $before.$after;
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
        $tag = strtolower($element->localName);

        if (!\in_array($tag, self::KNOWN, true)) {
            $this->simplified->add('inline.'.$tag);
        }

        return match ($tag) {
            'strong', 'b' => self::wrap('**', $this->children($element, $cell)),
            'em' => self::wrap(self::emphasis($element), $this->children($element, $cell)),
            'i' => $element->hasAttribute('data-icon') ? $this->icon() : self::wrap(self::emphasis($element), $this->children($element, $cell)),
            's', 'strike', 'del' => self::wrap('~~', $this->children($element, $cell)),
            'mark' => self::wrap('==', $this->children($element, $cell)),
            'code' => self::code($element->textContent ?? '', $cell),
            'a' => $this->anchor($element, $cell),
            'br' => self::BREAK,
            'sup' => $this->superscript($element, $cell),
            'ruby' => $this->ruby($element, $cell),
            default => $this->children($element, $cell),
        };
    }

    /**
     * Spaces and line breaks at the ends go outside the marks, which must touch the text.
     */
    private static function wrap(string $mark, string $text): string
    {
        $inner = trim($text, ' '.self::BREAK);

        if ('' === $inner) {
            return $text;
        }

        $start = strspn($text, ' '.self::BREAK);

        return substr($text, 0, $start).$mark.$inner.$mark.substr($text, $start + \strlen($inner));
    }

    /**
     * An underscore beside another element, whose asterisks would join those of the emphasis; an asterisk beside a text,
     * where an underscore inside a word is only a character.
     */
    private static function emphasis(Element $element): string
    {
        return array_any([$element->previousSibling, $element->nextSibling], static fn (?Node $node): bool => $node instanceof Element && 'br' !== strtolower($node->localName)) ? '_' : '*';
    }

    private static function code(string $text, bool $cell): string
    {
        $text = preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $text) ?? '';

        if ('' === trim($text)) {
            return $text;
        }

        preg_match_all('/`+/', $text, $runs);
        $fence = str_repeat('`', 1 + max([0, ...array_map(\strlen(...), $runs[0])]));
        $space = str_starts_with($text, '`') || str_ends_with($text, '`') || str_starts_with($text, ' ') || str_ends_with($text, ' ') ? ' ' : '';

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
        $inner = trim($text, ' '.self::BREAK);

        if ('' === $url || '' === $inner) {
            return $text;
        }

        if (str_contains($inner, self::BREAK)) {
            $this->simplified->add('inline.br');
        }

        $start = strspn($text, ' '.self::BREAK);

        return substr($text, 0, $start).'['.str_replace(self::BREAK, ' ', $inner).']('.$this->destination($url).')'.substr($text, $start + \strlen($inner));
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
            $tag = $child instanceof Element ? strtolower($child->localName) : '';

            if ('rt' === $tag) {
                $readings[] = $child->textContent ?? '';
            } elseif ('rp' !== $tag) {
                $base .= $child->textContent ?? '';
            }
        }

        if (!$cell && 1 === \count($readings) && 1 === preg_match('/^(?![A-Za-z.#:])[^{}|\\\\\s]{1,100}$/Du', $base) && 1 === preg_match('/^[^{}|\\\\\s]{1,100}$/Du', $readings[0])) {
            return '{'.$base.'|'.$readings[0].'}';
        }

        $this->simplified->add('inline.ruby');

        return self::escape($base).([] === $readings ? '' : ' ('.self::escape(implode(' ', $readings)).')');
    }
}
