<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * The values of one use of a template, read by name as the template resolved them when it was built: a column of the
 * innermost rows that has it, a field, or a variable.
 *
 * @internal
 */
final readonly class Scene
{
    private Names $names;

    /**
     * @param array<string, string>                      $texts     the text fields by name, checked
     * @param array<string, list<array<string, string>>> $rows      the rows by name, checked
     * @param array<string, string>                      $variables by path
     */
    public function __construct(
        public Template $template,
        private array $texts,
        private array $rows,
        private array $variables,
    ) {
        $this->names = $template->names();
    }

    /**
     * The text a name writes: a column of the current row, a text field or a variable.
     *
     * @param list<Field>                 $repeating the rows being repeated, the outermost first
     * @param list<array<string, string>> $current   the row of each, in the same order
     */
    public function text(string $path, array $repeating, array $current): string
    {
        [$kind, , $index] = $this->names->resolve($path, $repeating);

        return match ($kind) {
            Names::COLUMN => $current[$index][$path],
            Names::VARIABLE => $this->variables[$path],
            default => $this->texts[$path],
        };
    }

    /**
     * Whether a name holds something: rows with at least one row, or a text that is not blank.
     *
     * @param list<Field>                 $repeating
     * @param list<array<string, string>> $current
     */
    public function holds(string $path, array $repeating, array $current): bool
    {
        if (Names::ROWS === $this->names->resolve($path, $repeating)[0]) {
            return [] !== $this->rows($path);
        }

        return '' !== trim($this->text($path, $repeating, $current));
    }

    /**
     * @return list<array<string, string>>
     */
    public function rows(string $name): array
    {
        return $this->rows[$name];
    }
}
