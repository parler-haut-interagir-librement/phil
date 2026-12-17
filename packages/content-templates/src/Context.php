<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use DateTimeZone;
use Phil\ContentTemplates\Exception\InvalidFill;
use Stringable;

/**
 * What the application knows when a template is used: the value of each variable by its path, and the timezone in
 * which `today` and `now` are written. A value the template does not name is never read; a variable it names and the
 * context leaves out is blank.
 */
final readonly class Context
{
    /**
     * @param array<string, string> $values
     */
    private function __construct(
        public array $values,
        public DateTimeZone $timezone,
    ) {
    }

    /**
     * @param array<string, string|Stringable|int|float|null> $values by path, as `['author.name' => 'Ana']`
     *
     * @throws InvalidFill when a value is not valid UTF-8 or longer than 10 000 characters
     */
    public static function of(array $values = [], ?DateTimeZone $timezone = null): self
    {
        $strings = [];

        foreach ($values as $path => $value) {
            $strings[$path] = Values::text($value, 'the variable "'.$path.'"');
        }

        return new self($strings, $timezone ?? new DateTimeZone('UTC'));
    }
}
