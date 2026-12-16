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
 * end. When the cut leaves nothing, as in a reply written under the quote, the whole text is the reply. The full text
 * is never lost: the message keeps it beside the reply.
 */
final class ReplyExtractor
{
    public const int MAX_LINES = 10000;

    private const array HEADERS = [
        '/^on\b.{1,300}\bwrote\s*:\s*$/iu',
        '/^le\b.{1,300}\ba\s+écrit\s*:\s*$/iu',
        '/^-{2,}\s*(?:original message|message d\'origine|forwarded message|message transféré)\s*-{2,}\s*$/iu',
        '/^_{20,}\s*$/u',
    ];

    public static function extract(string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text), self::MAX_LINES + 1);
        $lines = \array_slice($lines, 0, self::MAX_LINES);

        $count = \count($lines);
        $lastPlain = null;

        for ($i = 0; $i < $count; ++$i) {
            $line = trim($lines[$i]);
            $lastPlain = '' === $line || str_starts_with($line, '>') ? $lastPlain : $i;
        }

        if (null === $lastPlain) {
            return trim($text);
        }

        for ($i = 0; $i < $count; ++$i) {
            if (self::cutsAt($lines, $i, $count, $lastPlain)) {
                $reply = trim(implode("\n", \array_slice($lines, 0, $i)));

                return '' === $reply ? trim($text) : $reply;
            }
        }

        return trim($text);
    }

    /**
     * @param list<string> $lines
     */
    private static function cutsAt(array $lines, int $i, int $count, int $lastPlain): bool
    {
        $line = trim($lines[$i]);

        if ('--' === rtrim($lines[$i]) || self::isHeader($line)) {
            return true;
        }

        if ($i + 1 < $count && '' !== $line && self::isHeader($line.' '.$lines[$i + 1])) {
            return true;
        }

        if (1 === preg_match('/^(?:from|de)\s*:\s*\S/i', $line)) {
            if (array_any(\array_slice($lines, $i + 1, 3), static fn (string $field): bool => 1 === preg_match('/^(?:sent|date|envoyé|to|à|subject|objet)\s*:/iu', trim($field)))) {
                return true;
            }
        }

        // A quoted line after the last line of plain text starts the block of quotes that runs to the end.
        return $i > $lastPlain;
    }

    private static function isHeader(string $line): bool
    {
        return array_any(self::HEADERS, static fn (string $pattern): bool => 1 === preg_match($pattern, $line));
    }
}
