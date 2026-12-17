<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidTemplate;

/**
 * A field the person fills when using a template: a text, or rows — the decisions of a meeting, each with its owner and
 * its date — that a `{{#each}}` block repeats. Its prompt says what to write; it is shown while writing and never
 * written into the content.
 */
final readonly class Field
{
    public const int MAX_LABEL_LENGTH = 200;

    public const int MAX_PROMPT_LENGTH = 500;

    public const int MAX_COLUMNS = 16;

    /**
     * @param list<self> $columns
     */
    private function __construct(
        public string $name,
        public string $label,
        public string $prompt,
        public bool $required,
        public array $columns,
    ) {
    }

    /**
     * @throws InvalidTemplate when the name, the label or the prompt is out of its bounds
     */
    public static function text(string $name, string $label, string $prompt = '', bool $required = false): self
    {
        return new self(self::checkName($name), self::checkLabel($label), self::checkPrompt($prompt), $required, []);
    }

    /**
     * Rows of text columns; required, the list needs at least one row.
     *
     * @param list<self> $columns 1 to 16 text fields of distinct names
     *
     * @throws InvalidTemplate when a value is out of its bounds, or a column is itself rows or repeats a name
     */
    public static function rows(string $name, string $label, array $columns, string $prompt = '', bool $required = false): self
    {
        if ([] === $columns || \count($columns) > self::MAX_COLUMNS) {
            throw InvalidTemplate::because(\sprintf('the rows "%s" have no column or more than 16', $name));
        }

        $names = [];

        foreach ($columns as $column) {
            if ($column->isRows()) {
                throw InvalidTemplate::because(\sprintf('the column "%s" of the rows "%s" is itself rows', $column->name, $name));
            }

            if (\in_array($column->name, $names, true)) {
                throw InvalidTemplate::because(\sprintf('the rows "%s" repeat the column "%s"', $name, $column->name));
            }

            $names[] = $column->name;
        }

        return new self(self::checkName($name), self::checkLabel($label), self::checkPrompt($prompt), $required, $columns);
    }

    public function isRows(): bool
    {
        return [] !== $this->columns;
    }

    public function column(string $name): ?self
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }

    private static function checkName(string $name): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name)) {
            throw InvalidTemplate::because(\sprintf('the field name "%s" is not 1 to 64 lower-case letters, digits or "_", starting with a letter', $name));
        }

        return $name;
    }

    private static function checkLabel(string $label): string
    {
        $label = trim($label);
        $length = mb_strlen($label, 'UTF-8');

        if (0 === $length || $length > self::MAX_LABEL_LENGTH || !mb_check_encoding($label, 'UTF-8')) {
            throw InvalidTemplate::because('a field label is not 1 to 200 characters of UTF-8');
        }

        return $label;
    }

    private static function checkPrompt(string $prompt): string
    {
        $prompt = trim($prompt);

        if (mb_strlen($prompt, 'UTF-8') > self::MAX_PROMPT_LENGTH || !mb_check_encoding($prompt, 'UTF-8')) {
            throw InvalidTemplate::because('a field prompt is longer than 500 characters or is not UTF-8');
        }

        return $prompt;
    }
}
