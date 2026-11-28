<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidScale;

/**
 * A level of a scale: its code, its name, and whether a person rated at it is proficient.
 */
final readonly class ScaleLevel
{
    public const int MAX_NAME_BYTES = 255;

    public function __construct(
        public string $code,
        public string $name,
        public bool $proficient = false,
    ) {
        $problem = Text::identifierProblem($code);

        if (null !== $problem) {
            throw InvalidScale::because(\sprintf('the code of a level %s', $problem));
        }

        $problem = Text::textProblem($name, self::MAX_NAME_BYTES, true);

        if (null !== $problem) {
            throw InvalidScale::because(\sprintf('the name of the level "%s" %s', $code, $problem));
        }
    }
}
