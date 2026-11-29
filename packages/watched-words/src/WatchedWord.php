<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Internal\Folder;

/**
 * One entry of a watch list: a pattern, what to do when it appears, and the argument the action needs.
 *
 * A words pattern is a word or a phrase of up to eight words, compared whole: `ass` never matches inside `class`.
 * A `*` stands for any letters inside a word, at most four per word, and a lone `*` for any one word of a phrase.
 * A regex pattern is a PCRE expression without delimiters, matched on the text as typed, Unicode-aware and
 * case-insensitive unless the entry is case-sensitive.
 */
final readonly class WatchedWord
{
    public const int MAX_PATTERN_LENGTH = 200;

    public const int MAX_REGEX_BYTES = 500;

    public const int MAX_WORDS = 8;

    public const int MAX_STARS_PER_WORD = 4;

    public const int MAX_REPLACEMENT_LENGTH = 200;

    public const int MAX_TAG_LENGTH = 64;

    private const string DELIMITER = "\x01";

    /** The pattern, without the spaces around it. */
    public string $pattern;

    /** The replacement, the normalised address or the tag, by action; null for the actions that take none. */
    public ?string $argument;

    /**
     * @throws InvalidInput when a value is out of bounds, naming the entry
     */
    public function __construct(
        public string $id,
        string $pattern,
        public Action $action,
        ?string $argument = null,
        public PatternKind $kind = PatternKind::Words,
        public bool $caseSensitive = false,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\-]{0,127}$/D', $id)) {
            throw InvalidInput::because('An entry identifier holds 1 to 128 ASCII letters, digits, `_`, `.`, `:` or `-`, and starts with a letter or a digit.');
        }

        $this->pattern = match ($kind) {
            PatternKind::Words => $this->checkWords($id, $pattern),
            PatternKind::Regex => $this->checkRegex($id, $pattern, $caseSensitive),
        };
        $this->argument = $this->checkArgument($id, $action, $argument);
    }

    /**
     * The delimited expression of a regex entry, with its flags; null for a words entry.
     */
    public function regex(): ?string
    {
        return PatternKind::Regex === $this->kind ? $this->delimit($this->pattern, $this->caseSensitive) : null;
    }

    private function checkWords(string $id, string $pattern): string
    {
        $pattern = $this->text($id, $pattern, 'pattern');
        $length = mb_strlen($pattern, 'UTF-8');

        if ($length < 1 || $length > self::MAX_PATTERN_LENGTH) {
            throw InvalidInput::because(\sprintf('A words pattern holds 1 to %d characters.', self::MAX_PATTERN_LENGTH), $id);
        }

        $words = Folder::words($pattern, true) ?? [];

        if (\count($words) > self::MAX_WORDS) {
            throw InvalidInput::because(\sprintf('A words pattern holds at most %d words.', self::MAX_WORDS), $id);
        }

        $literal = false;

        foreach ($words as [$word]) {
            if (preg_match_all('/\*++/', $word) > self::MAX_STARS_PER_WORD) {
                throw InvalidInput::because(\sprintf('A word of a pattern holds at most %d stars.', self::MAX_STARS_PER_WORD), $id);
            }

            $literal = $literal || '' !== trim($word, Folder::STAR);
        }

        if (!$literal) {
            throw InvalidInput::because('A words pattern holds at least one letter or digit besides its stars.', $id);
        }

        return $pattern;
    }

    private function checkRegex(string $id, string $pattern, bool $caseSensitive): string
    {
        if ('' === $pattern || \strlen($pattern) > self::MAX_REGEX_BYTES) {
            throw InvalidInput::because(\sprintf('A regex pattern holds 1 to %d bytes.', self::MAX_REGEX_BYTES), $id);
        }

        if (!mb_check_encoding($pattern, 'UTF-8') || str_contains($pattern, self::DELIMITER) || str_contains($pattern, "\0")) {
            throw InvalidInput::because('A regex pattern is UTF-8 text without the bytes 0 and 1.', $id);
        }

        set_error_handler(static fn (): bool => true);

        $empty = preg_match($this->delimit($pattern, $caseSensitive), '');
        restore_error_handler();

        if (false === $empty) {
            throw InvalidInput::because('The regex pattern does not compile: '.preg_last_error_msg().'.', $id);
        }

        if (1 === $empty) {
            throw InvalidInput::because('A regex pattern that matches an empty text would match every text.', $id);
        }

        return $pattern;
    }

    private function checkArgument(string $id, Action $action, ?string $argument): ?string
    {
        if (!$action->takesArgument()) {
            if (null !== $argument) {
                throw InvalidInput::because(\sprintf('The action "%s" takes no argument.', $action->value), $id);
            }

            return null;
        }

        if (null === $argument) {
            throw InvalidInput::because(\sprintf('The action "%s" needs an argument.', $action->value), $id);
        }

        return match ($action) {
            Action::Link => $this->link($id, $argument),
            Action::Tag => $this->tag($id, $argument),
            default => $this->replacement($id, $argument),
        };
    }

    private function replacement(string $id, string $argument): string
    {
        $argument = $this->text($id, $argument, 'replacement');

        if (mb_strlen($argument, 'UTF-8') > self::MAX_REPLACEMENT_LENGTH) {
            throw InvalidInput::because(\sprintf('A replacement holds at most %d characters.', self::MAX_REPLACEMENT_LENGTH), $id);
        }

        return $argument;
    }

    private function link(string $id, string $argument): string
    {
        try {
            return Url::fromString($argument)->toString();
        } catch (InvalidUrl $invalidUrl) {
            throw InvalidInput::because('A link is an absolute http or https address: '.$invalidUrl->getMessage(), $id);
        }
    }

    private function tag(string $id, string $argument): string
    {
        $argument = $this->text($id, $argument, 'tag');

        if (1 !== preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N} _\-]*[\p{L}\p{N}])?$/u', $argument) || mb_strlen($argument, 'UTF-8') > self::MAX_TAG_LENGTH) {
            throw InvalidInput::because(\sprintf('A tag holds 1 to %d letters, digits, spaces, `_` or `-`, and starts and ends with a letter or a digit.', self::MAX_TAG_LENGTH), $id);
        }

        return $argument;
    }

    private function text(string $id, string $value, string $what): string
    {
        if (!mb_check_encoding($value, 'UTF-8') || 1 === preg_match('/[\p{Cc}\p{Cf}]/u', $value)) {
            throw InvalidInput::because(\sprintf('A %s is UTF-8 text without control or format characters.', $what), $id);
        }

        return trim($value);
    }

    private function delimit(string $pattern, bool $caseSensitive): string
    {
        return self::DELIMITER.$pattern.self::DELIMITER.($caseSensitive ? 'u' : 'iu');
    }
}
