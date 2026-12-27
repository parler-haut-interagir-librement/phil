<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

/**
 * Finds the plurals of a message written in the format of ICU, and writes their `#` as a number that keeps its
 * decimals.
 *
 * ICU chooses the form of a number from the way the message writes it: "1.0 stars" and "1 star" are two forms in
 * English. A `#` writes 1.0 as "1", so an ordinary preview would never show the first.
 */
final class IcuPluralText
{
    private const string CASES = '/\G\{\s*([^\s,{}]+)\s*,\s*(plural|selectordinal|select)\s*,(\s*offset:)?/';

    private int $at = 0;

    private string $written = '';

    /** @var array<string, bool> whether each argument counts, rather than only ranks */
    private array $arguments = [];

    /**
     * What each open brace holds: `cases` with the argument whose `#` its texts write, or `text` with the same.
     *
     * @var list<array{'cases'|'text', string|null}>
     */
    private array $open = [];

    private function __construct(
        private readonly string $message,
        private readonly ?string $decimals,
    ) {
    }

    /**
     * The arguments a message counts, each named once.
     *
     * @return list<string>
     */
    public static function arguments(string $message): array
    {
        $text = new self($message, null);
        $text->read();

        return array_map(strval(...), array_keys($text->arguments));
    }

    /**
     * Whether the message only ranks, as in "1st" and "2nd", and counts nothing.
     */
    public static function isOrdinal(string $message): bool
    {
        $text = new self($message, null);
        $text->read();

        return [] !== $text->arguments && !\in_array(true, $text->arguments, true);
    }

    /**
     * The message with each `#` written with that many decimals.
     */
    public static function withDecimals(string $message, int $decimals): string
    {
        $text = new self($message, '0.'.str_repeat('0', max(1, $decimals)));
        $text->read();

        return $text->written;
    }

    private function read(): void
    {
        $length = \strlen($this->message);

        while ($this->at < $length) {
            [$kind, $argument] = array_last($this->open) ?? ['text', null];

            if ('cases' === $kind) {
                $this->readCases($argument);
            } else {
                $this->readText($argument);
            }
        }
    }

    private function readCases(?string $argument): void
    {
        $brace = $this->message[$this->at] ?? '';

        if ('{' === $brace) {
            $this->open[] = ['text', $argument];
        } elseif ('}' === $brace) {
            array_pop($this->open);
        }

        $this->copy(1);
    }

    private function readText(?string $argument): void
    {
        $this->copy(strcspn($this->message, "'{}#", $this->at));

        match ($this->message[$this->at] ?? '') {
            "'" => $this->readQuote(null !== $argument),
            '{' => $this->readArgument(),
            '}' => $this->close(),
            '#' => $this->readNumber($argument),
            default => null,
        };
    }

    private function readArgument(): void
    {
        if (1 !== preg_match(self::CASES, $this->message, $match, 0, $this->at)) {
            $this->copy(strcspn($this->message, '}', $this->at) + 1);

            return;
        }

        [$header, $argument, $kind] = $match;

        if ('select' !== $kind) {
            $this->arguments[$argument] = 'plural' === $kind || ($this->arguments[$argument] ?? false);
        }

        // With an offset, `#` is not the number given: it is left as it is.
        $this->open[] = ['cases', 'plural' === $kind && !isset($match[3]) ? $argument : null];
        $this->copy(\strlen($header));
    }

    private function readNumber(?string $argument): void
    {
        if (null === $argument || null === $this->decimals) {
            $this->copy(1);

            return;
        }

        // No space before the pattern: ICU would write it.
        $this->written .= '{'.$argument.', number,'.$this->decimals.'}';
        ++$this->at;
    }

    /**
     * Text between apostrophes is literal when it starts with a sign of the format; two apostrophes are one.
     */
    private function readQuote(bool $inPlural): void
    {
        $next = $this->message[$this->at + 1] ?? '';

        if (!\in_array($next, $inPlural ? ['{', '}', '#', '|'] : ['{', '}', '|'], true)) {
            $this->copy(2);

            return;
        }

        $this->copy(strcspn($this->message, "'", $this->at + 1) + 2);
    }

    private function close(): void
    {
        array_pop($this->open);
        $this->copy(1);
    }

    private function copy(int $length): void
    {
        $this->written .= substr($this->message, $this->at, $length);
        $this->at += $length;
    }
}
