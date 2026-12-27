<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use Phil\SearchQuery\ParserLimits;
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
        return Pattern::match('~\G(?:'.$pattern.')~su', $this->text, $this->position);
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

        return new Span(mb_strlen($before, 'UTF-8'), mb_strlen($inside, 'UTF-8'), $this->utf16($before), $this->utf16($inside));
    }

    /**
     * Past the limit, a remark is dropped, and a problem that leaves something out takes the place of the last remark:
     * the query still says that it is not complete.
     *
     * @param array<string, string> $parameters
     */
    public function report(ProblemKind $kind, int $start, array $parameters = []): void
    {
        if (\count($this->problems) >= ParserLimits::PROBLEMS) {
            $last = $kind->leavesOut() ? array_find_key(array_reverse($this->problems, true), static fn (Problem $problem): bool => !$problem->kind->leavesOut()) : null;

            if (null === $last) {
                return;
            }

            array_splice($this->problems, $last, 1);
        }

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

    private function utf16(string $text): int
    {
        return intdiv(\strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
