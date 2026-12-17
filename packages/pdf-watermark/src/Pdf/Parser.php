<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

use Closure;
use Phil\PdfWatermark\Exception\UnreadablePdf;

/**
 * Reads PDF objects from bytes, at a position: the syntax of ISO 32000-2, section 7.3. It never decodes a stream; it
 * refuses what it cannot read rather than guessing.
 *
 * @internal
 */
final class Parser
{
    public const string WHITESPACE = "\x00\t\n\x0C\r ";

    private const string DELIMITERS = "\x00\t\n\x0C\r ()<>[]{}/%";

    private const int MAX_DEPTH = 64;

    private int $position = 0;

    private readonly int $length;

    /**
     * @param (Closure(Reference): mixed)|null $resolve reads the object a reference points to, for the `/Length` of a
     *                                                  stream kept apart from its dictionary
     */
    public function __construct(
        private readonly string $bytes,
        private readonly ?Closure $resolve = null,
    ) {
        $this->length = \strlen($bytes);
    }

    public function moveTo(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    public function position(): int
    {
        return $this->position;
    }

    /**
     * Skips whitespace and comments.
     */
    public function skipSpace(): void
    {
        while (true) {
            $this->position += strspn($this->bytes, self::WHITESPACE, $this->position);

            if ('%' !== ($this->bytes[$this->position] ?? '')) {
                return;
            }

            $this->position += strcspn($this->bytes, "\r\n", $this->position);
        }
    }

    /**
     * Whether the keyword comes next, after whitespace, followed by a delimiter or the end; moves past it if so.
     */
    public function keyword(string $keyword): bool
    {
        $this->skipSpace();
        $end = $this->position + \strlen($keyword);

        if (substr($this->bytes, $this->position, \strlen($keyword)) !== $keyword || 1 === strcspn($this->bytes[$end] ?? ' ', self::DELIMITERS)) {
            return false;
        }

        $this->position = $end;

        return true;
    }

    /**
     * Reads a non-negative integer, or returns `null` and stays where it was.
     */
    public function integer(): ?int
    {
        $this->skipSpace();

        if (1 !== preg_match('/\G\d+/', $this->bytes, $match, 0, $this->position)) {
            return null;
        }

        $this->position += \strlen($match[0]);

        return (int) $match[0];
    }

    /**
     * Reads the next value, a reference included.
     */
    public function value(int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw UnreadablePdf::because('its objects are nested too deep.');
        }

        $this->skipSpace();

        return match ($this->bytes[$this->position] ?? '') {
            '' => throw UnreadablePdf::because('it ends where a value was expected.'),
            '/' => $this->name(),
            '(' => $this->literal(),
            '<' => '<' === ($this->bytes[$this->position + 1] ?? '') ? $this->dictionary($depth) : $this->hexadecimal(),
            '[' => $this->array($depth),
            '+', '-', '.', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' => $this->number(),
            default => $this->constant(),
        };
    }

    /**
     * Reads the indirect object at the offset: its value, or its stream.
     *
     * @return array{int, int, mixed} the number, the generation and the value
     */
    public function indirect(int $offset): array
    {
        if ($offset < 0 || 1 !== preg_match('/\G[\x00\t\n\x0C\r ]*(\d+)[\x00\t\n\x0C\r ]+(\d+)[\x00\t\n\x0C\r ]+obj/', $this->bytes, $match, 0, $offset)) {
            throw UnreadablePdf::because(\sprintf('no object starts at offset %d.', $offset));
        }

        $this->position = $offset + \strlen($match[0]);
        $value = $this->value();

        if ($value instanceof Dictionary && $this->keyword('stream')) {
            $value = new Stream($value, $this->streamData($value));
        }

        return [(int) $match[1], (int) $match[2], $value];
    }

    private function streamData(Dictionary $dictionary): string
    {
        $start = $this->position + strspn($this->bytes, "\r", $this->position, 1);
        $start += strspn($this->bytes, "\n", $start, 1);
        $length = $dictionary->get('Length');

        if ($length instanceof Reference && $this->resolve instanceof Closure) {
            $length = ($this->resolve)($length);
        }

        // A negative length would read the stream backwards from its start; a length past the end of the file finds no
        // endstream there, and the search below then finds it.
        if (\is_int($length) && $length >= 0) {
            // Clamped so that a length of PHP_INT_MAX, as the parser reads more digits, cannot overflow to a float.
            $after = $start + min($length, $this->length);
            $after += strspn($this->bytes, self::WHITESPACE, $after);

            if ('endstream' === substr($this->bytes, $after, 9)) {
                $this->position = $after + 9;

                return substr($this->bytes, $start, $length);
            }
        }

        $end = strpos($this->bytes, 'endstream', $start);

        if (false === $end) {
            throw UnreadablePdf::because('a stream has no end.');
        }

        $this->position = $end + 9;
        $data = substr($this->bytes, $start, $end - $start);

        return str_ends_with($data, "\r\n") ? substr($data, 0, -2) : rtrim($data, "\r\n");
    }

    private function name(): Name
    {
        $length = strcspn($this->bytes, self::DELIMITERS, $this->position + 1);
        $raw = substr($this->bytes, $this->position + 1, $length);
        $this->position += 1 + $length;

        return new Name((string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $hex): string => pack('H2', $hex[1]), $raw));
    }

    private function literal(): string
    {
        $value = '';
        $depth = 1;
        ++$this->position;

        while ($this->position < $this->length) {
            $character = $this->bytes[$this->position++];

            if ('\\' === $character) {
                $value .= $this->escaped();

                continue;
            }

            if ('(' === $character) {
                ++$depth;
            } elseif (')' === $character && 0 === --$depth) {
                return $value;
            }

            $value .= $character;
        }

        throw UnreadablePdf::because('a string has no end.');
    }

    private function escaped(): string
    {
        $character = $this->bytes[$this->position] ?? '';

        if (1 === preg_match('/\G[0-7]{1,3}/', $this->bytes, $octal, 0, $this->position)) {
            $this->position += \strlen($octal[0]);

            return \chr((int) octdec($octal[0]) & 0xFF);
        }

        if ("\r" === $character || "\n" === $character) {
            $this->position += "\r\n" === substr($this->bytes, $this->position, 2) ? 2 : 1;

            return '';
        }

        ++$this->position;

        return match ($character) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            'b' => "\x08",
            'f' => "\x0C",
            default => $character,
        };
    }

    private function hexadecimal(): string
    {
        $end = strpos($this->bytes, '>', $this->position);

        if (false === $end) {
            throw UnreadablePdf::because('a hexadecimal string has no end.');
        }

        $digits = str_replace(str_split(self::WHITESPACE), '', substr($this->bytes, $this->position + 1, $end - $this->position - 1));
        $this->position = $end + 1;

        if ('' !== $digits && !ctype_xdigit($digits)) {
            throw UnreadablePdf::because('a hexadecimal string holds something else than digits.');
        }

        // An odd last digit is followed by a 0, as `pack()` does.
        return pack('H*', $digits);
    }

    private function dictionary(int $depth): Dictionary
    {
        $entries = [];
        $this->position += 2;

        while (true) {
            $this->skipSpace();

            if ('>>' === substr($this->bytes, $this->position, 2)) {
                $this->position += 2;

                return new Dictionary($entries);
            }

            if ('/' !== ($this->bytes[$this->position] ?? '')) {
                throw UnreadablePdf::because('a dictionary has a key that is not a name.');
            }

            $entries[$this->name()->value] = $this->value($depth + 1);
        }
    }

    /**
     * @return list<mixed>
     */
    private function array(int $depth): array
    {
        $items = [];
        ++$this->position;

        while (true) {
            $this->skipSpace();

            if (']' === ($this->bytes[$this->position] ?? '')) {
                ++$this->position;

                return $items;
            }

            $items[] = $this->value($depth + 1);
        }
    }

    private function number(): int|float|Reference
    {
        if (1 !== preg_match('/\G[+-]?(?:\d+(\.\d*)?|\.\d+)/', $this->bytes, $match, 0, $this->position)) {
            throw UnreadablePdf::because(\sprintf('a number is expected at offset %d.', $this->position));
        }

        $this->position += \strlen($match[0]);

        if (str_contains($match[0], '.')) {
            return (float) $match[0];
        }

        if (ctype_digit($match[0])) {
            $after = $this->position;

            if (null !== ($generation = $this->integer()) && $this->keyword('R')) {
                return new Reference((int) $match[0], $generation);
            }

            $this->position = $after;
        }

        return (int) $match[0];
    }

    private function constant(): ?bool
    {
        foreach (['true' => true, 'false' => false, 'null' => null] as $keyword => $value) {
            if ($this->keyword($keyword)) {
                return $value;
            }
        }

        throw UnreadablePdf::because(\sprintf('a value is expected at offset %d.', $this->position));
    }
}
