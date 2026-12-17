<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * What a name between braces means in a template: a column of the rows being repeated, the innermost first, a field,
 * or a variable. Decided from the declarations alone, never from the values: a column left blank stays blank, and
 * never shows the field or the variable of the same name around it.
 *
 * @internal
 */
final readonly class Names
{
    public const string COLUMN = 'column';

    public const string TEXT = 'text';

    public const string ROWS = 'rows';

    public const string VARIABLE = 'variable';

    /**
     * @param array<string, Field> $fields by name
     */
    public function __construct(
        private array $fields,
        private Variables $variables,
    ) {
    }

    /**
     * What a name means: a column of the innermost rows that have it, with the column and the place of those rows in
     * `$repeating`; else a text field or rows, with the field; else a variable — declared or not, which `knows()` says.
     *
     * @param list<Field> $repeating the rows being repeated, the outermost first
     *
     * @return array{0: self::COLUMN|self::TEXT|self::ROWS|self::VARIABLE, 1: ?Field, 2: int}
     */
    public function resolve(string $path, array $repeating): array
    {
        for ($i = \count($repeating) - 1; $i >= 0; --$i) {
            $column = $repeating[$i]->column($path);

            if (null !== $column) {
                return [self::COLUMN, $column, $i];
            }
        }

        $field = $this->fields[$path] ?? null;

        if (null !== $field) {
            return [$field->isRows() ? self::ROWS : self::TEXT, $field, -1];
        }

        return [self::VARIABLE, null, -1];
    }

    /**
     * Whether the variable is declared.
     */
    public function knows(string $path): bool
    {
        return $this->variables->has($path);
    }
}
