<?php

declare(strict_types=1);

namespace Phil\Dictionary\Import;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\WordForm;

/**
 * Reads a lexicon in plain text, the words of a trade or of a game world, and sets aside the lines it cannot take
 * instead of failing on the first one.
 *
 * One word per line, optionally followed by a tab and how often it occurs; blank lines and lines opened by `#` are
 * skipped. A word appears once, compared as WordForm compares words.
 */
final class LexiconImport
{
    /**
     * Longer than any word of a natural language, short enough that a pasted paragraph is caught.
     */
    public const int MAX_LENGTH = WordForm::MAX_LENGTH;

    /**
     * @param iterable<string> $lines
     */
    public static function read(iterable $lines): ImportedLexicon
    {
        $frequencies = [];
        $firstLineOf = [];
        $rejections = [];
        $number = 0;
        foreach ($lines as $line) {
            ++$number;
            if (1 === $number && str_starts_with($line, "\u{FEFF}")) {
                $line = substr($line, 3);
            }
            if ('' === trim($line) || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $reason = self::refusal($line, $firstLineOf);
            if (null !== $reason) {
                $rejections[] = Rejection::of($number, $line, $reason);
                continue;
            }
            [$word, $frequency] = self::fields($line);
            $firstLineOf[(string) WordForm::key($word)] = $number;
            $frequencies[$word] = $frequency;
        }

        return new ImportedLexicon($frequencies, $rejections);
    }

    /**
     * @throws InvalidLexicalData for a file that cannot be opened
     */
    public static function readFile(string $path): ImportedLexicon
    {
        return self::read(Lines::of($path));
    }

    /**
     * @param array<string, int> $firstLineOf the line of each word already taken, by WordForm key
     */
    private static function refusal(string $line, array $firstLineOf): ?string
    {
        if (!mb_check_encoding($line, 'UTF-8')) {
            return 'The line is not written in UTF-8.';
        }
        $fields = explode("\t", $line);
        if (\count($fields) > 2) {
            return 'A line holds a word, then a tab and its frequency at most.';
        }
        $word = trim($fields[0]);
        if ('' === $word) {
            return 'A line opens with its word.';
        }
        if (1 === preg_match('/[\s\p{Cc}\p{Cf}]/u', $word)) {
            return 'A line holds one word, without spaces or control characters.';
        }
        if (mb_strlen($word, 'UTF-8') > self::MAX_LENGTH) {
            return \sprintf('A word is %d characters long at most.', self::MAX_LENGTH);
        }
        if (isset($fields[1]) && 1 !== preg_match('/^\d{1,18}$/', trim($fields[1]))) {
            return 'The frequency is a whole number, zero or more.';
        }
        $key = (string) WordForm::key($word);
        if (isset($firstLineOf[$key])) {
            return \sprintf('The word is already listed on line %d.', $firstLineOf[$key]);
        }

        return null;
    }

    /**
     * @return array{string, int}
     */
    private static function fields(string $line): array
    {
        $fields = explode("\t", $line);

        return [trim($fields[0]), (int) trim($fields[1] ?? '1')];
    }
}
