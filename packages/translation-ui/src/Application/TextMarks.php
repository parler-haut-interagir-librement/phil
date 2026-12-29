<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

/**
 * Invisible marks around a text, which say in the finished page which segment it comes from. They are characters of
 * the private use area of plane 16 — no font of icons uses them — and pass through the escaping of a template, an
 * attribute or a JSON string. The number they carry is written with such characters too, so that nothing of it is left
 * in a slug or a truncated text.
 */
final class TextMarks
{
    /** What opens a marked text, ends its number and closes it. */
    public const string OPEN = "\u{10FFF0}";

    public const string NUMBERED = "\u{10FFF1}";

    public const string CLOSE = "\u{10FFF2}";

    private const int DIGIT_ZERO = 0x10FFE0;

    /** Each mark in bytes, in a JSON or JavaScript string, as a character reference, or in the query of an address. */
    private const string ANY = '\xF4\x8F\xBF[\xA0-\xB2]|\\\\u[dD][bB][fF][fF]\\\\u[dD][fF](?:[eE][0-9a-fA-F]|[fF][0-2])|&\#[xX]10[fF][fF](?:[eE][0-9a-fA-F]|[fF][0-2]);|%[fF]4%8[fF]%[bB][fF]%(?:[aA][0-9a-fA-F]|[bB][0-2])';

    /**
     * The most marks in a row, whatever tabs and line breaks are between them. A page writes seven between two texts, and
     * the patterns below read each run again from every mark in it.
     */
    private const int MAX_RUN = 16;

    /**
     * A browser drops the tabs and the line breaks of an address, and the spaces and control characters at its start; it
     * reads a backslash as a slash, and a character reference without its semicolon.
     */
    private const string GRAMMAR = '(?(DEFINE)
            (?<mark>'.self::ANY.')
            (?<end>;|(?![0-9]))
            (?<hexend>;|(?![0-9a-f]))
            (?<gap>[\t\r\n]|&\#(?:0*(?:9|10|13)(?&end)|x0*[9ad](?&hexend))|&(?:tab|newline);|\\\\(?:[tnr]|u000[9ad]|x0[9ad]))
            (?<blank>[\x00-\x20]++|&\#(?:0*(?:[12]?[0-9]|3[0-2])(?&end)|x0*(?:1?[0-9a-f]|20)(?&hexend))|(?&gap)|\\\\(?:[bfv]|(?:u00|x)(?:[01][0-9a-f]|20)))
            (?<between>(?:(?&mark)|(?&gap))*+)
            (?<slash>[/\\\\]|&\#(?:0*(?:47|92)(?&end)|x0*(?:2f|5c)(?&hexend))|&b?sol;|\\\\(?:u00|x)(?:2f|5c))
            (?<colon>:|&\#(?:0*58(?&end)|x0*3a(?&hexend))|&colon;|\\\\(?:u00|x)3a)
            (?<slashes>(?&slash)(?&between)(?&slash))
            (?<script>(?:j(?&between)a(?&between)v(?&between)a|v(?&between)b)(?&between)s(?&between)c(?&between)r(?&between)i(?&between)p(?&between)t(?&between)(?&colon))
            (?<scheme>(?:[a-z0-9+.-]|(?&mark)|(?&gap))++)
            (?<address>(?&colon)(?:(?&between)(?=(?&slash))|(?&mark)*+(?=[a-z0-9?\#%+._\~\xC3-\xE1\xE3-\xF4-])))
        )';

    private const string LONG_RUN = '~'.self::GRAMMAR.'(?:(?&mark)(?&gap)*+){'.(self::MAX_RUN + 1).',}+~xi';

    /** Where the text without its marks would be an address or a tag that it was not with them. */
    private const string REVEALING = '~'.self::GRAMMAR.'
        (?&slash)(?&gap)*+(?&mark)(?&between)(?&slash)
        |(?&mark)(?&between)(?&slashes)
        |(?:(?&mark)(?&between))?(?&script)
        |</?[a-z][a-z0-9:-]*+(?&mark)
        |<[/!?]?(?&mark)++(?=[a-z/!?-])
        |<!-(?&mark)++(?=-)
        |\sstyle\s*=\s*(?:"[^"]*+"|\'[^\']*+\')
        ~xi';

    /**
     * A value that starts with marks and spaces, then an address. Elsewhere, a space ends the address or the text before it.
     */
    private const string START = '~'.self::GRAMMAR.'
        (?:^|(?<=["\'`=,;(<>]|\\\\u00(?:22|27|3[bcde])|\\\\x(?:22|27|3[bcde])))
        (?&blank)*+(?&mark)(?:(?&mark)|(?&blank))*+
        (?:(?&slashes)|(?&script)|(?=[a-z])(?&scheme)(?:(?&address)|(*SKIP)(*FAIL))|(*SKIP)(*FAIL))
        ~xi';

    /**
     * What may be the scheme of an address, up to its colon. Without one, the search goes on after all that was read: the
     * time follows the length of the text.
     */
    private const string SCHEME = '~'.self::GRAMMAR.'(?&scheme)(?:(?&address)|(*SKIP)(*FAIL))~xi';

    /** The first letter of a scheme, with the marks before it; the one of an escaped tab or line break is none. */
    private const string SCHEME_START = '~'.self::GRAMMAR.'(?&gap)(*SKIP)(*FAIL)|(?:(?&mark)(?&between)|(?<![a-z0-9+.-]))[a-z]~xi';

    private function __construct()
    {
    }

    public static function wrap(int $number, string $text): string
    {
        $digits = implode('', array_map(static fn (string $digit): string => mb_chr(self::DIGIT_ZERO + (int) hexdec($digit), 'UTF-8'), str_split(dechex($number))));

        return self::OPEN.$digits.self::NUMBERED.self::strip($text).self::CLOSE;
    }

    /**
     * A marked text cut at its marks: the number of the segment that opens, `false` where one closes, and the texts
     * between.
     *
     * @return list<int|string|false>
     */
    public static function split(string $text): array
    {
        $pieces = preg_split('/(\x{10FFF0}[\x{10FFE0}-\x{10FFEF}]{1,8}\x{10FFF1}|\x{10FFF2})/u', $text, flags: \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);

        if (false === $pieces) {
            return [self::strip($text)];
        }

        return array_map(static fn (string $piece): int|string|false => match (true) {
            self::CLOSE === $piece => false,
            str_starts_with($piece, self::OPEN) && str_ends_with($piece, self::NUMBERED) => self::number($piece),
            default => self::strip($piece),
        }, $pieces);
    }

    /**
     * Whether a text may hold marks, in any of their forms.
     */
    public static function isIn(string $text): bool
    {
        return 1 === preg_match('/'.self::ANY.'/', $text);
    }

    /**
     * The text without its marks. Whatever was checked with a mark in it stays harmless: where removing one would make an
     * address, a tag, a style or another mark, U+FFFD takes its place.
     */
    public static function strip(string $text): string
    {
        return self::isIn($text) ? self::cleaned($text) : $text;
    }

    private static function cleaned(string $text): string
    {
        $replace = static fn (array $match): string => self::replace($match[0]);
        $safe = preg_replace_callback([self::LONG_RUN, self::START, self::REVEALING], $replace, $text);
        $safe = null === $safe ? null : preg_replace_callback(self::SCHEME, static fn (array $match): string => self::unmade($match[0]), $safe);

        // When PCRE reaches one of its limits, no mark is removed without a trace.
        return self::replace((string) preg_replace('/'.self::ANY.'/', '', $safe ?? self::replace($text)));
    }

    /**
     * What ends in a colon, with U+FFFD for the marks from the first letter that may start a scheme.
     */
    private static function unmade(string $address): string
    {
        return 1 === preg_match(self::SCHEME_START, $address, $match, \PREG_OFFSET_CAPTURE)
            ? substr($address, 0, $match[0][1]).self::replace(substr($address, $match[0][1]))
            : $address;
    }

    /**
     * U+FFFD in place of each run of marks, written as the first of them.
     */
    private static function replace(string $text): string
    {
        return (string) preg_replace_callback('/(?:'.self::ANY.')++/', static fn (array $match): string => match ($match[0][0]) {
            '\\' => '\ufffd',
            '&' => '&#xFFFD;',
            '%' => '%EF%BF%BD',
            default => "\u{FFFD}",
        }, $text);
    }

    private static function number(string $mark): int
    {
        $digits = array_map(static fn (string $character): string => dechex(mb_ord($character, 'UTF-8') - self::DIGIT_ZERO), \array_slice(mb_str_split($mark, 1, 'UTF-8'), 1, -1));

        return (int) hexdec(implode('', $digits));
    }
}
