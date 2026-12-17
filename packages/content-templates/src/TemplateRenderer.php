<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Syntax\Block;
use Phil\ContentTemplates\Syntax\Node;
use Phil\ContentTemplates\Syntax\Text;
use Phil\ContentTemplates\Syntax\UjoBlock;
use Phil\ContentTemplates\Syntax\UjoDocument;
use Phil\ContentTemplates\Syntax\UjoText;
use Phil\ContentTemplates\Syntax\Value;
use Psr\Clock\ClockInterface;
use stdClass;

/**
 * Fills a template with the values of its fields and the variables of the context, each written escaped for the format
 * of the template, and gives a copy of the text: for a UJO template, the JSON of the filled document, each repeated
 * block written once per row, its copies named `<id>-<row>`, each conditional block kept or left out.
 */
final readonly class TemplateRenderer
{
    public const int MAX_ROWS = 500;

    public const int MAX_OUTPUT_BYTES = 1_048_576;

    public const int MAX_BLOCKS = 10_000;

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<array-key, mixed> $values by field name: a text — a string, a number, a `Stringable` or null — for a
     *                                        text field, a list of rows, each an array of texts by column, for rows
     *
     * @throws InvalidFill   when a value names no field, has the wrong shape or is out of its bounds, or the text would
     *                       be longer than 1 MiB
     * @throws MissingFields when required fields are blank
     */
    public function render(Template $template, array $values = [], ?Context $context = null, ?string $locale = null): RenderedContent
    {
        $context ??= Context::of();
        [$texts, $rows] = $this->fill($template, $values);
        $key = $template->localeFor($locale);
        $text = '';

        $this->write($template->nodes($key), new Scene($template, $texts, $rows, $this->variables($template, $context)), [], [], $text);

        return new RenderedContent($text, $template->id, $key, $template->format);
    }

    /**
     * The template filled for a person who picks one, side by side with the others: each text field written as its
     * label between brackets, each rows field as one row of its column labels, and each variable the context leaves
     * out as its path between brackets; `today` and `now` as `render()` writes them.
     */
    public function preview(Template $template, ?Context $context = null, ?string $locale = null): RenderedContent
    {
        $context ??= Context::of();
        $values = [];
        $variables = $context->values;

        foreach ($template->fields() as $field) {
            $values[$field->name] = $field->isRows()
                ? [array_combine(
                    array_map(static fn (Field $column): string => $column->name, $field->columns),
                    array_map(static fn (Field $column): string => '['.$column->label.']', $field->columns),
                )]
                : '['.$field->label.']';
        }

        foreach (array_keys($template->variables->all()) as $path) {
            $variables[$path] ??= '['.$path.']';
        }

        return $this->render($template, $values, Context::of($variables, $context->timezone), $locale);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array{0: array<string, string>, 1: array<string, list<array<string, string>>>}
     */
    private function fill(Template $template, array $values): array
    {
        foreach (array_keys($values) as $name) {
            if (!$template->field((string) $name) instanceof Field) {
                throw InvalidFill::because(\sprintf('the template has no field "%s"', $name));
            }
        }

        $texts = [];
        $rows = [];
        $missing = [];

        foreach ($template->fields() as $field) {
            $value = $values[$field->name] ?? null;

            if (!$field->isRows()) {
                $texts[$field->name] = Values::text($value, \sprintf('the field "%s"', $field->name));

                if ($field->required && '' === trim($texts[$field->name])) {
                    $missing[] = $field->name;
                }

                continue;
            }

            $rows[$field->name] = $this->rows($field, $value ?? [], $missing);

            if ($field->required && [] === $rows[$field->name]) {
                $missing[] = $field->name;
            }
        }

        if ([] !== $missing) {
            throw MissingFields::named($missing);
        }

        return [$texts, $rows];
    }

    /**
     * @param list<string> $missing
     *
     * @return list<array<string, string>>
     */
    private function rows(Field $field, mixed $value, array &$missing): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_ROWS) {
            throw InvalidFill::because(\sprintf('the rows "%s" are not a list of at most 500 rows', $field->name));
        }

        $rows = [];

        foreach ($value as $index => $row) {
            $number = $index + 1;

            if (!\is_array($row)) {
                throw InvalidFill::because(\sprintf('the row %d of "%s" is not an array of columns', $number, $field->name));
            }

            foreach (array_keys($row) as $name) {
                if (!$field->column((string) $name) instanceof Field) {
                    throw InvalidFill::because(\sprintf('the rows "%s" have no column "%s"', $field->name, $name));
                }
            }

            $cells = [];

            foreach ($field->columns as $column) {
                $cells[$column->name] = Values::text($row[$column->name] ?? null, \sprintf('the column "%s" of the row %d of "%s"', $column->name, $number, $field->name));

                if ($column->required && '' === trim($cells[$column->name])) {
                    $missing[] = $field->name.'.'.$number.'.'.$column->name;
                }
            }

            $rows[] = $cells;
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private function variables(Template $template, Context $context): array
    {
        $now = $this->clock->now()->setTimezone($context->timezone);
        $values = [];

        foreach (array_keys($template->variables->all()) as $path) {
            $values[$path] = match ($path) {
                Variables::TODAY => $now->format('Y-m-d'),
                Variables::NOW => $now->format('Y-m-d H:i'),
                default => $context->values[$path] ?? '',
            };
        }

        return $values;
    }

    /**
     * @param list<Node>                  $nodes
     * @param list<Field>                 $repeating the rows being repeated, the outermost first
     * @param list<array<string, string>> $current   the row of each, in the same order
     */
    private function write(array $nodes, Scene $scene, array $repeating, array $current, string &$text): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Text) {
                $text .= $node->text;
            } elseif ($node instanceof Value) {
                $text .= $scene->template->format->escape($scene->text($node->path, $repeating, $current));
            } elseif ($node instanceof Block) {
                $this->block($node, $scene, $repeating, $current, $text);
            } elseif ($node instanceof UjoDocument) {
                // A UJO document is the whole body.
                $text = $this->ujo($node, $scene);
            }

            if (\strlen($text) > self::MAX_OUTPUT_BYTES) {
                throw InvalidFill::because('the filled text would be longer than 1 MiB');
            }
        }
    }

    /**
     * @param list<Field>                 $repeating
     * @param list<array<string, string>> $current
     */
    private function block(Block $block, Scene $scene, array $repeating, array $current, string &$text): void
    {
        if ('each' !== $block->kind) {
            $holds = $scene->holds($block->path, $repeating, $current);
            $this->write($holds === ('if' === $block->kind) ? $block->body : $block->otherwise, $scene, $repeating, $current, $text);

            return;
        }

        $rows = $scene->rows($block->path);
        $field = $scene->template->rowsField($block->path);

        if ([] === $rows) {
            $this->write($block->otherwise, $scene, $repeating, $current, $text);
        }

        foreach ($rows as $row) {
            $this->write($block->body, $scene, [...$repeating, $field], [...$current, $row], $text);
        }
    }

    private function ujo(UjoDocument $document, Scene $scene): string
    {
        $json = ['blocks' => $this->ujoData($document->blocks, $scene, [], [], '', new UjoBudget())];

        if (null !== $document->version) {
            $json['version'] = $document->version;
        }

        return json_encode($json, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<array-key, mixed>     $data      blocks, or the data of one
     * @param list<Field>                 $repeating
     * @param list<array<string, string>> $current
     * @param string                      $suffix    the row numbers of the repetitions around, `-2-1`
     *
     * @return array<array-key, mixed>
     */
    private function ujoData(array $data, Scene $scene, array $repeating, array $current, string $suffix, UjoBudget $budget): array
    {
        $written = [];

        foreach ($data as $key => $value) {
            if ($value instanceof UjoBlock && array_is_list($data)) {
                array_push($written, ...$this->ujoCopies($value, $scene, $repeating, $current, $suffix, $budget));
            } elseif ($value instanceof UjoBlock) {
                // Outside a list, the parser accepts only a block always written once.
                $written[$key] = $this->ujoBlock($value, $scene, $repeating, $current, $suffix, $budget);
            } elseif ($value instanceof UjoText) {
                $text = '';
                $this->write($value->nodes, $scene, $repeating, $current, $text);
                $written[$key] = $budget->text($text);
            } elseif (\is_array($value)) {
                $written[$key] = $this->ujoData($value, $scene, $repeating, $current, $suffix, $budget);
            } else {
                $written[$key] = $value;
            }
        }

        return $written;
    }

    /**
     * @param list<Field>                 $repeating
     * @param list<array<string, string>> $current
     *
     * @return list<array<string, mixed>> the block once, never, or once per row
     */
    private function ujoCopies(UjoBlock $block, Scene $scene, array $repeating, array $current, string $suffix, UjoBudget $budget): array
    {
        if ('each' !== $block->kind) {
            $kept = null === $block->kind || $scene->holds($block->path, $repeating, $current) === ('if' === $block->kind);

            return $kept ? [$this->ujoBlock($block, $scene, $repeating, $current, $suffix, $budget)] : [];
        }

        $field = $scene->template->rowsField($block->path);
        $copies = [];

        foreach ($scene->rows($block->path) as $index => $row) {
            $copies[] = $this->ujoBlock($block, $scene, [...$repeating, $field], [...$current, $row], $suffix.'-'.($index + 1), $budget);
        }

        return $copies;
    }

    /**
     * @param list<Field>                 $repeating
     * @param list<array<string, string>> $current
     *
     * @return array<string, mixed>
     */
    private function ujoBlock(UjoBlock $block, Scene $scene, array $repeating, array $current, string $suffix, UjoBudget $budget): array
    {
        $budget->block();
        $data = $this->ujoData($block->data, $scene, $repeating, $current, $suffix, $budget);
        // UJO writes empty data and tunes as objects; PHP would write an empty array as a list.
        $written = ['id' => $block->id.$suffix, 'type' => $block->type, 'data' => [] === $data ? new stdClass() : $data];

        if ([] !== $block->tunes) {
            $written['tunes'] = $block->tunes;
        }

        return $written;
    }
}
