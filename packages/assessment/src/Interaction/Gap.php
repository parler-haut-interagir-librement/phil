<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidQuestion;

/**
 * A gap of a text to fill, with the 1 to 10 texts it accepts, compared as a short answer is, without wildcards.
 */
final readonly class Gap
{
    public const int MAX_LENGTH = 100;

    /**
     * @param list<string> $accepted
     */
    public function __construct(
        public array $accepted,
        public bool $caseSensitive = false,
    ) {
        if ([] === $accepted || \count($accepted) > 10) {
            throw InvalidQuestion::because('A gap accepts 1 to 10 texts.');
        }

        foreach ($accepted as $text) {
            if ('' === trim($text) || mb_strlen($text) > self::MAX_LENGTH || str_contains($text, '*') || !mb_check_encoding($text, 'UTF-8')) {
                throw InvalidQuestion::because(\sprintf('A text a gap accepts is non-empty, without "*", and %d characters at most.', self::MAX_LENGTH));
            }
        }
    }

    public function accepts(string $answer): bool
    {
        $given = TextMatch::normalize($answer, $this->caseSensitive);

        return array_any($this->accepted, fn (string $text): bool => TextMatch::normalize($text, $this->caseSensitive) === $given);
    }
}
