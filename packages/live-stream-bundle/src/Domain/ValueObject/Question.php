<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion;

/**
 * A question of the audience, as it was written, and when it was asked.
 */
final readonly class Question
{
    public const int MAX_LENGTH = 500;

    public string $text;

    public function __construct(
        public string $id,
        string $text,
        public DateTimeImmutable $askedAt,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) {
            throw InvalidQuestion::because('A question identifier is 1 to 64 letters, digits, "-" or "_".');
        }

        // Invalid UTF-8 makes preg_replace() return null, refused as empty.
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ('' === $normalized || mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidQuestion::because(\sprintf('A question is 1 to %d characters of UTF-8.', self::MAX_LENGTH));
        }

        $this->text = $normalized;
    }
}
