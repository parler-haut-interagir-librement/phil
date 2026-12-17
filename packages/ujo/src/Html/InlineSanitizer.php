<?php

declare(strict_types=1);

namespace Phil\Ujo\Html;

use Generator;
use Phil\Ujo\Exception\InputTooComplex;
use Phil\Ujo\Exception\InputTooLarge;
use Phil\Ujo\Exception\InvalidConfiguration;
use Phil\Ujo\Json\JsonDecoder;

/**
 * Keeps of an HTML fragment the elements a profile allows, written back in one canonical form, and nothing else.
 *
 * The fragment is read token by token as the tokenizer of HTML5 reads it: text, start tags with their attributes, end
 * tags, comments — abrupt `<!-->` and bogus `<!doctype>`, `<?…>`, `</ …>` included —, and the content of `xmp`,
 * `plaintext`, `noembed`, `noframes` and the other elements whose content is text. Text is decoded as HTML5 decodes its
 * character references — a legacy name without semicolon, `&#0;` as U+FFFD — and escaped again. An element no tool
 * of the profile writes is unwrapped — its text is kept —, except `script`, `style` and the other elements of
 * `DROPPED`, dropped with their content unless the profile reads them, as `rich` reads `math`. A tool kept only within
 * another is unwrapped elsewhere: a ruby's reading outside a ruby. Attributes a tool does not name are dropped, and
 * those it names are cleaned. Elements are closed in order: a stray end tag is ignored, and what is still
 * open at the end is closed. A link is never nested in a link.
 *
 * A fragment longer than `maxBytes` is refused before it is read, by `sanitize()` and by `toText()`: the normalizer,
 * the renderer and the conversion to plain text all read inline HTML through them. The tags are found one at a time,
 * and a fragment holding more than `maxTokens` tags and comments is refused at the first one past the budget; one
 * nesting its elements deeper than `maxDepth` is refused by `sanitize()` at the element that goes past it.
 */
final readonly class InlineSanitizer
{
    /** The elements whose content is dropped with them. */
    public const array DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'textarea', 'select', 'svg', 'math', 'title', 'head', 'frameset', 'frame', 'applet', 'audio', 'video', 'canvas', 'form', 'annotation-xml'];

    private const array VOID = ['br', 'hr', 'img', 'wbr'];

    /**
     * A comment, closed by `-->` or `--!>`, abruptly by `<!-->` or `<!--->`, or by the end; a bogus comment, `<!…>`,
     * `<?…>` or `</` and no letter, up to `>`; `</>`, ignored; or a tag, its name running to a space, `/` or `>`, then
     * its attributes as `ATTRIBUTE` reads them, up to `>` or, for a tag cut by the end, which HTML5 drops, to the end.
     */
    private const string TOKEN = '~<!--(?:-?>|.*?(?:--!?>|\z))|<[!?][^>]*+(?:>|\z)|</(?:>|[^A-Za-z>][^>]*+(?:>|\z))|<(/?)([A-Za-z][^\t\n\f\r />]*+)((?:[\t\n\f\r /]++|[^\t\n\f\r />][^\t\n\f\r />=]*+(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+(?:"[^"]*+"?|\'[^\']*+\'?|[^\t\n\f\r >]*+))?)*+)(>?)~s';

    /** The elements whose content is text up to their end tag, and whether its character references are decoded. */
    private const array TEXT_CONTENT = ['script' => false, 'style' => false, 'xmp' => false, 'iframe' => false, 'noembed' => false, 'noframes' => false, 'noscript' => false, 'plaintext' => false, 'textarea' => true, 'title' => true];

    /** A numeric reference, `x` or nothing then its digits; or a named one, its semicolon and the `=` that follows. */
    private const string REFERENCE = '~&(?:#(?|([xX])([0-9A-Fa-f]++)|()([0-9]++));?|([A-Za-z][A-Za-z0-9]*+)(;?)(?=(=?)))~';

    /**
     * The names HTML5 still decodes without their semicolon, as in `&amp` or `&copy`; every other name needs it. None is
     * the start of another, so the first that starts a name is the longest.
     */
    private const string LEGACY = '~^(?:AElig|AMP|Aacute|Acirc|Agrave|Aring|Atilde|Auml|COPY|Ccedil|ETH|Eacute|Ecirc|Egrave|Euml|GT|Iacute|Icirc|Igrave|Iuml|LT|Ntilde|Oacute|Ocirc|Ograve|Oslash|Otilde|Ouml|QUOT|REG|THORN|Uacute|Ucirc|Ugrave|Uuml|Yacute|aacute|acirc|acute|aelig|agrave|amp|aring|atilde|auml|brvbar|ccedil|cedil|cent|copy|curren|deg|divide|eacute|ecirc|egrave|eth|euml|frac12|frac14|frac34|gt|iacute|icirc|iexcl|igrave|iquest|iuml|laquo|lt|macr|micro|middot|nbsp|not|ntilde|oacute|ocirc|ograve|ordf|ordm|oslash|otilde|ouml|para|plusmn|pound|quot|raquo|reg|sect|shy|sup1|sup2|sup3|szlig|thorn|times|uacute|ucirc|ugrave|uml|uuml|yacute|yen|yuml)~';

    /** What HTML5 reads a reference to a C1 control as: the character windows-1252 puts there. */
    private const array WINDOWS_1252 = [0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178];

    /**
     * What separates attributes, spaces and `/`; or an attribute, as the HTML5 tokenizer reads it: a name, its first
     * character possibly `=`, then maybe `=` and a value, quoted only when a quote opens it, so that `a=b"c` is `b"c`.
     */
    private const string ATTRIBUTE = '~[\t\n\f\r /]++|([^\t\n\f\r />][^\t\n\f\r />=]*+)(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+("[^"]*+"|\'[^\']*+\'|[^\t\n\f\r >]*+))?~';

    /** The elements of foreign content whose `<tag/>` is empty, where in HTML `/` is ignored. */
    private const array FOREIGN = ['math', 'svg'];

    /** The elements of MathML whose text is read as HTML reads it: a NUL there is ignored. */
    private const array MATHML_TEXT = ['mi', 'mo', 'mn', 'ms', 'mtext'];

    /** The start tags that close a formula, as HTML5 breaks out of foreign content: they are HTML. */
    private const array BREAKOUT = ['b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var'];

    /** The ceiling of a fragment, in bytes, unless configured: that of `JsonDecoder`, 4 MiB. */
    public const int DEFAULT_MAX_BYTES = JsonDecoder::DEFAULT_MAX_BYTES;

    /** The tags and comments read in a fragment, unless configured: more than a field of the normalizer can hold. */
    public const int DEFAULT_MAX_TOKENS = 100_000;

    /** How deep the elements of a fragment nest, unless configured: the depth of the tree a browser builds. */
    public const int DEFAULT_MAX_DEPTH = 512;

    /** @var array<string, InlineProfile> */
    private array $profiles;

    /**
     * @param array<string, InlineProfile> $profiles  profiles added to, or replacing, `rich`, `plain`, `mathml` and `raw`
     * @param int<1, max>                  $maxBytes  the longest fragment read, in bytes; a longer one is refused
     * @param int<1, max>                  $maxTokens the most tags and comments read in a fragment; one holding more is refused
     * @param int<1, max>                  $maxDepth  how deep the elements of a fragment nest; one nesting deeper is refused
     */
    public function __construct(
        array $profiles = [],
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxTokens = self::DEFAULT_MAX_TOKENS,
        private int $maxDepth = self::DEFAULT_MAX_DEPTH,
    ) {
        $this->profiles = [...['rich' => InlineProfile::rich(), 'plain' => InlineProfile::plain(), 'mathml' => InlineProfile::mathMl(), 'raw' => InlineProfile::raw()], ...$profiles];
    }

    public function withProfile(string $name, InlineProfile $profile): self
    {
        return new self([...$this->profiles, $name => $profile], $this->maxBytes, $this->maxTokens, $this->maxDepth);
    }

    public function profile(string $name): InlineProfile
    {
        return $this->profiles[$name] ?? throw InvalidConfiguration::unknownProfile($name);
    }

    /**
     * The fragment with only what the profile allows, in canonical form.
     *
     * @throws InputTooLarge   when the fragment is longer than the ceiling
     * @throws InputTooComplex when the fragment holds more tags than the budget, or nests deeper
     */
    public function sanitize(string $html, string $profile = 'rich'): string
    {
        InputTooLarge::check($html, $this->maxBytes);
        $tools = $this->profile($profile);
        $clean = '';
        /** @var array<int, array{string, string, bool}> $open the tag each open element was read as, written as ('' when unwrapped), and whether a NUL in its text is kept, up to `$depth` */
        $open = [];
        $depth = 0;
        /** @var array<string, int> $opened how many elements of each tag are open, so a stray end tag costs nothing */
        $opened = [];
        /** @var array<string, int> $inside how many elements written as each tag are open */
        $inside = [];

        foreach ($this->tokens($html, $tools) as [$kind, $name, $attributes]) {
            if ('text' === $kind) {
                $clean .= self::escape(str_replace("\0", ($open[$depth - 1][2] ?? false) ? "\u{FFFD}" : '', $name));

                continue;
            }

            if ('end' === $kind) {
                if (isset($opened[$name]) && 0 < $opened[$name]) {
                    do {
                        [$read, $written] = $open[--$depth];
                        --$opened[$read];
                        --$inside[$written];
                        $clean .= $this->end($written);
                    } while ($read !== $name);
                }

                continue;
            }

            $match = $tools->match($name, $attributes, $inside);
            $tag = '';

            if (null !== $match && ('a' !== $match[0]->tag || 0 === ($inside['a'] ?? 0))) {
                [$tool, $kept] = $match;
                $tag = $tool->tag;
                $clean .= '<'.$tag.$this->attributes($kept).'>';
            }

            if (!\in_array($name, self::VOID, true)) {
                if ($depth === $this->maxDepth) {
                    throw InputTooComplex::depth($this->maxDepth);
                }

                $open[$depth] = [$name, $tag, $this->keepsNul($name, $open[$depth - 1][2] ?? false)];
                ++$depth;
                $opened[$name] = ($opened[$name] ?? 0) + 1;
                $inside[$tag] = ($inside[$tag] ?? 0) + 1;
            }
        }

        while ($depth > 0) {
            $clean .= $this->end($open[--$depth][1]);
        }

        return $clean;
    }

    /**
     * The text of the fragment, decoded, without its elements; a line break becomes a new line.
     *
     * @throws InputTooLarge   when the fragment is longer than the ceiling
     * @throws InputTooComplex when the fragment holds more tags than the budget
     */
    public function toText(string $html): string
    {
        InputTooLarge::check($html, $this->maxBytes);
        $text = '';

        foreach ($this->tokens($html, $this->profiles['rich']) as [$kind, $name]) {
            $text .= match (true) {
                'text' === $kind => str_replace("\0", '', $name),
                'start' === $kind && 'br' === $name => "\n",
                default => '',
            };
        }

        return $text;
    }

    /**
     * Escapes a text for HTML, as content or as the value of an attribute.
     */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The tokens of a fragment: `['text', decoded text, []]`, `['start', tag, attributes]` and `['end', tag, []]`, tag
     * names in lower case; comments, a tag cut by the end and the content of the elements dropped — those of `DROPPED`
     * the profile does not read, up to the end tag that closes them and not that of one they hold — are left out. A
     * NUL between tags is left for the caller, as HTML5 ignores it or not by the element it is in. The tags are found
     * one at a time from where the last one ended, so that only one is held, and the fragment is refused at the first
     * tag past the budget. The content of an element of `TEXT_CONTENT` is one text, up to its end tag, as a browser
     * reads it: `<xmp><b>` shows `<b>`.
     *
     * @return Generator<int, array{string, string, array<string, string>}>
     *
     * @throws InputTooComplex when the fragment holds more tags and comments than the budget
     */
    private function tokens(string $html, InlineProfile $profile): Generator
    {
        $at = 0;
        // The element being dropped, while `$nested` of them are open.
        $dropping = '';
        $nested = 0;
        $read = 0;

        while (1 === preg_match(self::TOKEN, $html, $match, \PREG_OFFSET_CAPTURE, $at)) {
            if (++$read > $this->maxTokens) {
                throw InputTooComplex::tokens($this->maxTokens);
            }

            $text = substr($html, $at, $match[0][1] - $at);
            $at = $match[0][1] + \strlen($match[0][0]);
            [$name, $end, $attributes] = $this->tag($match);

            if (0 < $nested) {
                $nested = $this->nesting($dropping, $nested, $name, $end, $attributes);

                continue;
            }

            yield ['text', $this->decode($text), []];

            if ('' === $name) {
                continue;
            }

            if (\in_array($name, self::DROPPED, true) && !$profile->reads($name)) {
                $dropping = $name;
                $nested = $end || $this->closesItself($name, $attributes) ? 0 : 1;
            } else {
                yield $end ? ['end', $name, []] : ['start', $name, $this->parse($attributes)];
            }

            if (!$end && isset(self::TEXT_CONTENT[$name])) {
                $content = $this->textContent($html, $at, $name);
                $at += \strlen($content);

                if (0 === $nested) {
                    yield ['text', $this->rawText($name, $content), []];
                }
            }
        }

        $rest = substr($html, $at);

        if (0 === $nested) {
            yield ['text', $this->decode($rest), []];
        }
    }

    /**
     * The content of an element of `TEXT_CONTENT` starting at `$at`: up to its end tag, or to the end of the fragment,
     * where `plaintext` always runs.
     */
    private function textContent(string $html, int $at, string $name): string
    {
        if ('plaintext' !== $name && 1 === preg_match('~</'.$name.'[\t\n\f\r />]~i', $html, $match, \PREG_OFFSET_CAPTURE, $at)) {
            return substr($html, $at, $match[0][1] - $at);
        }

        return substr($html, $at);
    }

    /**
     * The tag `TOKEN` matched: its name in lower case, whether it ends an element, and its attributes; no name for a
     * comment, and for a tag the end of the fragment cuts before its `>`, which HTML5 drops.
     *
     * @param array<int, array{string, int}> $match
     *
     * @return array{string, bool, string}
     */
    private function tag(array $match): array
    {
        $cut = '' === ($match[4][0] ?? '');

        return [$cut ? '' : strtolower($match[2][0] ?? ''), '/' === ($match[1][0] ?? ''), $match[3][0] ?? ''];
    }

    /**
     * How many elements named as the one being dropped are open once a tag is read inside it: its end tag closes the
     * innermost, and another of its start tags opens one, as in `<template><template></template>`.
     */
    private function nesting(string $dropping, int $nested, string $name, bool $end, string $attributes): int
    {
        if ($name !== $dropping || (!$end && $this->closesItself($name, $attributes))) {
            return $nested;
        }

        return $end ? $nested - 1 : $nested + 1;
    }

    /**
     * Whether a start tag ends with `/>` and empties an element of foreign content, `<svg/>`, where HTML ignores the
     * `/`; a `/` that ends an unquoted value, `<svg x=y/>`, does not.
     */
    private function closesItself(string $name, string $attributes): bool
    {
        if (!\in_array($name, self::FOREIGN, true)) {
            return false;
        }

        preg_match_all(self::ATTRIBUTE, $attributes, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $last = end($matches);

        // Only a value holds `=`, and a value ending with `/` is unquoted; what is left is the `/` of a separator.
        return false !== $last && str_ends_with($last[0], '/') && !str_contains($last[0], '=');
    }

    /**
     * Whether a NUL in the text of an element is U+FFFD, as in a formula, where HTML5 reads it as foreign content: an
     * element of MathML other than its tokens, read as HTML, and other than a breakout tag, which leaves the formula.
     */
    private function keepsNul(string $name, bool $inFormula): bool
    {
        return ('math' === $name || ($inFormula && !\in_array($name, self::BREAKOUT, true))) && !\in_array($name, self::MATHML_TEXT, true);
    }

    /**
     * The content of an element of `TEXT_CONTENT`, its references decoded where HTML5 decodes them, a NUL as U+FFFD.
     */
    private function rawText(string $name, string $content): string
    {
        return str_replace("\0", "\u{FFFD}", self::TEXT_CONTENT[$name] ? $this->decode($content) : $content);
    }

    /**
     * @return array<string, string>
     */
    private function parse(string $attributes): array
    {
        preg_match_all(self::ATTRIBUTE, $attributes, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $parsed = [];

        foreach ($matches as $match) {
            if (null === $match[1]) {
                continue;
            }

            $value = $match[2] ?? '';
            $value = \in_array($value[0] ?? '', ['"', "'"], true) ? substr($value, 1, -1) : $value;
            $parsed[strtolower($match[1])] ??= str_replace("\0", "\u{FFFD}", $this->decode($value, inAttribute: true));
        }

        return $parsed;
    }

    /**
     * The end tag of an element written as `$tag`; nothing for an element unwrapped.
     */
    private function end(string $tag): string
    {
        return '' === $tag ? '' : '</'.$tag.'>';
    }

    /**
     * The character references of a text decoded as HTML5 decodes them; in an attribute, a legacy name without its
     * semicolon followed by a letter, a digit or `=` stays as it is, so that `?a=1&copy=2` keeps its query.
     */
    private function decode(string $text, bool $inAttribute = false): string
    {
        return preg_replace_callback(self::REFERENCE, fn (array $reference): string => $this->reference($reference, $inAttribute), $text) ?? $text;
    }

    /**
     * A reference `REFERENCE` matched: the whole of it, then the `x` and the digits of a number, or after two empty
     * groups a name, its semicolon and the `=` that follows it.
     *
     * @param array<string> $reference
     */
    private function reference(array $reference, bool $inAttribute): string
    {
        $name = $reference[3] ?? '';

        if ('' === $name) {
            [, $base, $digits] = $reference;

            return $this->character((float) ('' === $base ? $digits : hexdec($digits)));
        }

        [$whole, , , , $semicolon, $equals] = $reference;
        $decoded = html_entity_decode('&'.$name.';', \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        if (';' === $semicolon && '&'.$name.';' !== $decoded) {
            return $decoded;
        }

        if (1 !== preg_match(self::LEGACY, $name, $legacy)) {
            return $whole;
        }

        $length = \strlen($legacy[0]);

        return $inAttribute && ($length < \strlen($name) || '=' === $equals)
            ? $whole
            : html_entity_decode('&'.$legacy[0].';', \ENT_QUOTES | \ENT_HTML5, 'UTF-8').substr($name, $length).$semicolon;
    }

    /**
     * The character a numeric reference names: U+FFFD for NUL, a surrogate or past the last code point.
     */
    private function character(float $codePoint): string
    {
        if (0.0 === $codePoint || $codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
            return "\u{FFFD}";
        }

        $character = (int) $codePoint;

        return mb_chr(self::WINDOWS_1252[$character] ?? $character, 'UTF-8');
    }

    /**
     * @param array<string, string> $attributes
     */
    private function attributes(array $attributes): string
    {
        $written = '';

        foreach ($attributes as $name => $value) {
            $written .= ' '.$name.'="'.self::escape($value).'"';
        }

        return $written;
    }
}
