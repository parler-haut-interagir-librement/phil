<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\ValueObject;

use Normalizer;
use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;

/**
 * One way a term is written: its label, a synonym, a plural, an abbreviation, or a spelling to correct. The text is
 * trimmed, its runs of white space become one space, and it is composed (NFC), so that
 * `ISBN  13` and `ISBN 13` are the same spelling. It holds 1 to 120 characters, valid UTF-8, no control character.
 */
final readonly class Spelling
{
    public const int MAX_LENGTH = 120;

    private function __construct(
        public string $text,
    ) {
    }

    public static function of(string $text): self
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidTerm::because('A spelling is valid UTF-8.');
        }

        $text = trim((string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text));

        $text = (string) Normalizer::normalize($text, Normalizer::FORM_C);

        if ('' === $text || mb_strlen($text) > self::MAX_LENGTH) {
            throw InvalidTerm::because(\sprintf('A spelling holds 1 to %d characters; "%s" does not.', self::MAX_LENGTH, mb_substr($text, 0, 40)));
        }

        if (1 === preg_match('/[\p{Cc}\p{Cf}]/u', $text)) {
            throw InvalidTerm::because(\sprintf('A spelling holds no control nor invisible formatting character; "%s" does.', mb_substr($text, 0, 40)));
        }

        return new self($text);
    }

    /**
     * The key two spellings share when they are the same word: the text itself when the case counts, else its lowercase.
     */
    public function key(bool $caseSensitive): string
    {
        return $caseSensitive ? $this->text : mb_strtolower($this->text);
    }
}
