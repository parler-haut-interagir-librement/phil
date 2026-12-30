<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * The reply a person wrote, without the message they answer or their signature, read from the text of a message in
 * English or in French.
 *
 * The text is cut at the first of: a quote header (`On … wrote:`, `Le … a écrit :`, written on one line or two), a
 * forward or original-message separator, an Outlook header block (`From:` then `Sent:`, `De :` then `Envoyé :`), the
 * line of underscores some programs draw, a signature delimiter (`-- `), or a block of quoted lines that runs to the
 * end. A quote header whose message is quoted with `>` does not cut when text follows, before any other of these marks:
 * the reply is written between the quotes, which it keeps. When the cut leaves nothing, as in a reply written under the
 * quote, the whole text is the reply. The full text is never lost: the message keeps it beside the reply.
 */
final class ReplyExtractor
{
    public const int MAX_LINES = 10000;

    private const array QUOTE_HEADERS = [
        '/^on\b.{1,300}\bwrote\s*:\s*$/iu',
        '/^le\b.{1,300}\ba\s+écrit\s*:\s*$/iu',
    ];

    private const array SEPARATORS = [
        '/^-{2,}\s*(?:original message|message d\'origine|forwarded message|message transféré)\s*-{2,}\s*$/iu',
        '/^_{20,}\s*$/u',
    ];

    public static function extract(string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text), self::MAX_LINES + 1);
        $lines = \array_slice($lines, 0, self::MAX_LINES);

        $count = \count($lines);
        $end = 0;

        for ($i = 0; $i < $count; ++$i) {
            $header = self::quoteHeaderLength($lines, $i);

            if (self::endsAt($lines, $i) || (null !== $header && !self::isQuotedFrom($lines, $i + $header))) {
                break;
            }

            if (null !== $header) {
                // The line after the header, blank or quoted, is passed with it.
                $i += $header;
            } elseif (!self::isBlankOrQuoted($lines[$i])) {
                $end = $i + 1;
            }
        }

        // Nothing was cut, or nothing would be left.
        return $end === $count || 0 === $end ? trim($text) : trim(implode("\n", \array_slice($lines, 0, $end)));
    }

    /**
     * Whether the first line that is not blank, from a line on, is a quoted one: some programs quote without a mark.
     *
     * @param list<string> $lines
     */
    private static function isQuotedFrom(array $lines, int $from): bool
    {
        while (isset($lines[$from]) && '' === trim($lines[$from])) {
            ++$from;
        }

        return isset($lines[$from]) && self::isBlankOrQuoted($lines[$from]);
    }

    private static function isBlankOrQuoted(string $line): bool
    {
        $line = trim($line);

        return '' === $line || str_starts_with($line, '>');
    }

    /**
     * Whether a signature, a separator or an Outlook header block starts at the line: nothing after it is the reply.
     *
     * @param list<string> $lines
     */
    private static function endsAt(array $lines, int $i): bool
    {
        $line = trim($lines[$i]);

        if ('--' === rtrim($lines[$i]) || self::matches(self::SEPARATORS, $line)) {
            return true;
        }

        return 1 === preg_match('/^(?:from|de)\s*:\s*\S/i', $line)
            && array_any(\array_slice($lines, $i + 1, 3), static fn (string $field): bool => 1 === preg_match('/^(?:sent|date|envoyé|to|à|subject|objet)\s*:/iu', trim($field)));
    }

    /**
     * How many lines the quote header that starts at the line takes: one or two, or null when none does.
     *
     * @param list<string> $lines
     *
     * @return int<1, 2>|null
     */
    private static function quoteHeaderLength(array $lines, int $i): ?int
    {
        $line = trim($lines[$i]);

        if (self::matches(self::QUOTE_HEADERS, $line)) {
            return 1;
        }

        return isset($lines[$i + 1]) && self::matches(self::QUOTE_HEADERS, $line.' '.$lines[$i + 1]) ? 2 : null;
    }

    /**
     * @param list<non-empty-string> $patterns
     */
    private static function matches(array $patterns, string $line): bool
    {
        return array_any($patterns, static fn (string $pattern): bool => 1 === preg_match($pattern, $line));
    }
}
