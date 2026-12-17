<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidTemplate;

/**
 * The closed set of variables a template may name, each a dotted path the application fills when the template is used:
 * a template never reaches any other value, and never runs code. The standard set holds `today` and `now`, written by
 * the clock, and `author.name` and `parent.title`, given by the application.
 */
final readonly class Variables
{
    public const string TODAY = 'today';

    public const string NOW = 'now';

    public const int MAX_VARIABLES = 64;

    /**
     * @param array<string, string> $descriptions by path
     */
    private function __construct(
        private array $descriptions,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public static function standard(): self
    {
        return self::none()
            ->with(self::TODAY, 'The date of the day, YYYY-MM-DD, in the timezone of the context.')
            ->with(self::NOW, 'The date and time, YYYY-MM-DD HH:MM, in the timezone of the context.')
            ->with('author.name', 'The name of the person who uses the template.')
            ->with('parent.title', 'The title of the container the content goes into.');
    }

    /**
     * The set with one more variable.
     *
     * @throws InvalidTemplate when the path is not 1 to 4 names of lower-case letters, digits or "_" joined by dots, is
     *                         already declared, is a prefix of a declared path or has one, or the set already holds 64
     */
    public function with(string $path, string $description): self
    {
        if (!Path::isValid($path)) {
            throw InvalidTemplate::because(\sprintf('the variable "%s" is not 1 to 4 names joined by dots', $path));
        }

        if (\count($this->descriptions) >= self::MAX_VARIABLES) {
            throw InvalidTemplate::because('a template names at most 64 variables');
        }

        foreach (array_keys($this->descriptions) as $declared) {
            if ($declared === $path || str_starts_with($declared, $path.'.') || str_starts_with($path, $declared.'.')) {
                throw InvalidTemplate::because(\sprintf('the variable "%s" overlaps "%s"', $path, $declared));
            }
        }

        return new self([...$this->descriptions, $path => trim($description)]);
    }

    public function has(string $path): bool
    {
        return isset($this->descriptions[$path]);
    }

    /**
     * Whether a field of that name would be read as the variable, or as the first name of one.
     */
    public function claims(string $name): bool
    {
        return array_any(array_keys($this->descriptions), static fn (string $declared): bool => $declared === $name || str_starts_with($declared, $name.'.'));
    }

    /**
     * @return array<string, string> the description of each variable, by path, in their order
     */
    public function all(): array
    {
        return $this->descriptions;
    }
}
