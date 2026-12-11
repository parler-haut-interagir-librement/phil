<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

use Phil\Assessment\Exception\InvalidQuestion;

/**
 * What one person gets beyond the others on an assessment: extra time, up to a day, and extra tries per question in
 * interactive mode, up to ten. The person is the identifier the application gives them.
 */
final readonly class Accommodation
{
    public const int MAX_EXTRA_SECONDS = 86_400;

    public const int MAX_EXTRA_TRIES = 10;

    public const int MAX_PERSON = 191;

    public function __construct(
        public string $person,
        public int $extraSeconds = 0,
        public int $extraTries = 0,
    ) {
        if ('' === $person || \strlen($person) > self::MAX_PERSON || !mb_check_encoding($person, 'UTF-8')) {
            throw InvalidQuestion::because(\sprintf('A person is named by 1 to %d bytes of UTF-8.', self::MAX_PERSON));
        }

        if ($extraSeconds < 0 || $extraSeconds > self::MAX_EXTRA_SECONDS || $extraTries < 0 || $extraTries > self::MAX_EXTRA_TRIES) {
            throw InvalidQuestion::because(\sprintf('An accommodation gives 0 to %d extra seconds and 0 to %d extra tries.', self::MAX_EXTRA_SECONDS, self::MAX_EXTRA_TRIES));
        }
    }
}
