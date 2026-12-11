<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit\Support;

use Phil\OpenBadges\Rdf\NQuads;
use RuntimeException;

/**
 * Reads the N-Quads of the W3C RDFC-1.0 suite into the quads the canonicalizer takes: escapes are resolved, then each
 * term is written again by `NQuads`, so that the canonical escaping under test is the library's own.
 *
 * Besides `\uXXXX` and `\UXXXXXXXX`, it reads `\u{…}`, which test060 of the suite uses.
 */
final class NQuadsReader
{
    private const string IRI = '<((?:[^>\\\\]|\\\\.)*)>';

    private const string BLANK = '(_:[A-Za-z0-9_][A-Za-z0-9_.\-]*)';

    private const string LITERAL = '"((?:[^"\\\\]|\\\\.)*)"(?:@([A-Za-z]+(?:-[A-Za-z0-9]+)*)|\^\^'.self::IRI.')?';

    private function __construct()
    {
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    public static function read(string $nquads): array
    {
        $quads = [];

        foreach (explode("\n", $nquads) as $line) {
            $line = trim($line);

            if ('' === $line || str_starts_with($line, '#')) {
                continue;
            }

            $terms = [];

            while (!str_starts_with($line, '.')) {
                [$term, $length] = self::term($line);
                $terms[] = $term;
                $line = ltrim(substr($line, $length));
            }

            if (3 !== \count($terms) && 4 !== \count($terms)) {
                throw new RuntimeException('Not a quad: '.$line);
            }

            $quads[] = [$terms[0], $terms[1], $terms[2], $terms[3] ?? ''];
        }

        return $quads;
    }

    /**
     * @return array{string, int} the term written by `NQuads`, and the length it took in the line
     */
    private static function term(string $line): array
    {
        if (1 === preg_match('/^'.self::IRI.'/u', $line, $match)) {
            return [NQuads::iri(self::unescape($match[1])), \strlen($match[0])];
        }

        if (1 === preg_match('/^'.self::BLANK.'/', $line, $match)) {
            return [rtrim($match[1], '.'), \strlen(rtrim($match[1], '.'))];
        }

        if (1 === preg_match('/^'.self::LITERAL.'/u', $line, $match)) {
            $lexical = self::unescape($match[1]);
            $language = ($match[2] ?? '') !== '' ? $match[2] : null;
            $datatype = ($match[3] ?? '') !== '' ? self::unescape($match[3]) : NQuads::XSD.'string';

            return [null === $language ? NQuads::literal($lexical, $datatype) : NQuads::literal($lexical, language: $language), \strlen($match[0])];
        }

        throw new RuntimeException('Not a term: '.$line);
    }

    private static function unescape(string $escaped): string
    {
        return (string) preg_replace_callback(
            '/\\\\(?:u\{([0-9A-Fa-f]+)\}|u([0-9A-Fa-f]{4})|U([0-9A-Fa-f]{8})|(.))/u',
            static function (array $match): string {
                $code = $match[1].($match[2] ?? '').($match[3] ?? '');

                if ('' !== $code) {
                    return mb_chr((int) hexdec($code), 'UTF-8');
                }

                $escaped = $match[4] ?? '';

                return ['t' => "\t", 'b' => "\x08", 'n' => "\n", 'r' => "\r", 'f' => "\x0C"][$escaped] ?? $escaped;
            },
            $escaped,
        );
    }
}
