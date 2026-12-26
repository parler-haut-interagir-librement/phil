<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use Phil\SearchQuery\Problem;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Span;

/**
 * A typed text, how far it was read, and the problems met so far.
 *
 * @internal
 */
final class Cursor
{
    /** In bytes. */
    public private(set) int $position = 0;

    /** @var list<Problem> */
    public private(set) array $problems = [];

    /**
     * @param string $text valid UTF-8
     */
    public function __construct(private readonly string $text)
    {
    }

    public function isAtEnd(): bool
    {
        return $this->position >= \strlen($this->text);
    }

    /**
     * What a pattern matches here, without reading it.
     *
     * @param string $pattern without delimiters
     *
     * @return array<array-key, string>|null
     */
    public function peek(string $pattern): ?array
    {
        return 1 === preg_match('~\G(?:'.$pattern.')~su', $this->text, $match, 0, $this->position) ? $match : null;
    }

    /**
     * What a pattern matches here, read.
     *
     * @param string $pattern without delimiters
     *
     * @return array<array-key, string>|null
     */
    public function take(string $pattern): ?array
    {
        $match = $this->peek($pattern);
        $this->position += \strlen($match[0] ?? '');

        return $match;
    }

    public function moveToEnd(): void
    {
        $this->position = \strlen($this->text);
    }

    /**
     * The span from a byte to here.
     */
    public function spanFrom(int $start): Span
    {
        $before = substr($this->text, 0, $start);
        $inside = $this->textFrom($start);

        return new Span(mb_strlen($before, 'UTF-8'), mb_strlen($inside, 'UTF-8'), self::utf16($before), self::utf16($inside));
    }

    /**
     * @param array<string, string> $parameters
     */
    public function report(ProblemKind $kind, int $start, array $parameters = []): void
    {
        $this->problems[] = new Problem($kind, $this->spanFrom($start), $this->textFrom($start), $parameters);
    }

    /**
     * Reports what is here without reading it.
     *
     * @param array<string, string> $parameters
     */
    public function remark(ProblemKind $kind, string $ahead, array $parameters = []): void
    {
        $start = $this->position;
        $this->position += \strlen($ahead);
        $this->report($kind, $start, $parameters);
        $this->position = $start;
    }

    private function textFrom(int $start): string
    {
        return substr($this->text, $start, $this->position - $start);
    }

    private static function utf16(string $text): int
    {
        return intdiv(\strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
