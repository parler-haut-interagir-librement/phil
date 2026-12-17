<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Syntax\Block;
use Phil\ContentTemplates\Syntax\Node;
use Phil\ContentTemplates\Syntax\Parser;
use Phil\ContentTemplates\Syntax\UjoBlock;
use Phil\ContentTemplates\Syntax\UjoDocument;
use Phil\ContentTemplates\Syntax\UjoParser;
use Phil\ContentTemplates\Syntax\UjoText;
use Phil\ContentTemplates\Syntax\Value;

/**
 * A template: what it is for, where it is offered, its body in one or more locales, the fields the person fills, with
 * their prompts, and guiding questions shown while writing and never written into the content.
 *
 * A template is checked whole when it is built: each body follows the syntax and names only its own fields and the
 * variables it declares. What is stored is therefore always usable.
 */
final readonly class Template
{
    public const int MAX_LABEL_LENGTH = 200;

    public const int MAX_DESCRIPTION_LENGTH = 1_000;

    public const int MAX_FIELDS = 64;

    public const int MAX_LOCALES = 32;

    public const int MAX_GUIDES = 20;

    public const int MAX_GUIDE_LENGTH = 500;

    /** The key of a body written for every locale. */
    public const string ANY_LOCALE = '';

    /**
     * @param non-empty-array<string, string>     $bodies   by locale, the first the default
     * @param array<string, Field>                $fields   by name, in their order
     * @param list<string>                        $guides
     * @param non-empty-array<string, list<Node>> $compiled by locale
     */
    private function __construct(
        public string $id,
        public string $label,
        public Purpose $purpose,
        public Scope $scope,
        public Format $format,
        public string $description,
        private array $bodies,
        private array $fields,
        public array $guides,
        public Variables $variables,
        private array $compiled,
    ) {
    }

    /**
     * @param string|non-empty-array<string, string> $body      one body for every locale, or one per locale — `en`,
     *                                                          `fr_CA` —, the first used when no other fits
     * @param list<Field>                            $fields    at most 64, of distinct names
     * @param list<string>                           $guides    at most 20 guiding questions of 1 to 500 characters
     * @param ?Scope                                 $scope     global when left out
     * @param ?Variables                             $variables the standard set when left out
     *
     * @throws InvalidSyntax   when a body does not follow the syntax or names what the template does not declare
     * @throws InvalidTemplate when a value is out of its bounds
     */
    public static function of(
        string $id,
        string $label,
        Purpose $purpose,
        string|array $body,
        array $fields = [],
        ?Scope $scope = null,
        Format $format = Format::Markdown,
        string $description = '',
        array $guides = [],
        ?Variables $variables = null,
    ): self {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,127}$/D', $id)) {
            throw InvalidTemplate::because('the identifier is not 1 to 128 lower-case letters, digits, "-", "_" or "."');
        }

        $scope ??= Scope::global();
        $variables ??= Variables::standard();
        $byName = self::fieldsByName($fields, $variables);
        $bodies = self::bodies($body);
        $names = new Names($byName, $variables);
        $compiled = [];

        foreach ($bodies as $locale => $text) {
            $compiled[$locale] = Format::Ujo === $format ? [UjoParser::parse($text)] : Parser::parse($text);
            self::check($compiled[$locale], $names, []);
        }

        return new self(
            $id,
            self::text($label, 1, self::MAX_LABEL_LENGTH, 'the label'),
            $purpose,
            $scope,
            $format,
            self::text($description, 0, self::MAX_DESCRIPTION_LENGTH, 'the description'),
            $bodies,
            $byName,
            self::guides($guides),
            $variables,
            $compiled,
        );
    }

    /**
     * The body as written, for the locale asked for: that locale, then its language — `fr` for `fr_CA` —, then the
     * body for every locale, then the first.
     */
    public function body(?string $locale = null): string
    {
        return $this->bodies[$this->localeFor($locale)];
    }

    /**
     * The key of the body used for the locale asked for: a locale such as `fr_ca`, or `''` for the body of every
     * locale.
     */
    public function localeFor(?string $locale): string
    {
        if (null !== $locale) {
            $normalized = strtolower(str_replace('-', '_', $locale));

            if (isset($this->bodies[$normalized])) {
                return $normalized;
            }

            $language = explode('_', $normalized)[0];

            if (isset($this->bodies[$language])) {
                return $language;
            }
        }

        // The body of every locale is the only body when there is one.
        return array_key_first($this->bodies);
    }

    /**
     * @return list<string> the locales of the bodies, `''` for the body of every locale
     */
    public function locales(): array
    {
        return array_keys($this->bodies);
    }

    /**
     * @return list<Field>
     */
    public function fields(): array
    {
        return array_values($this->fields);
    }

    public function field(string $name): ?Field
    {
        return $this->fields[$name] ?? null;
    }

    /**
     * @internal the rows a checked `{{#each}}` names, for the renderer
     */
    public function rowsField(string $name): Field
    {
        return $this->fields[$name];
    }

    /**
     * @internal the parsed body for the renderer
     *
     * @return list<Node>
     */
    public function nodes(string $locale): array
    {
        return $this->compiled[$locale] ?? [];
    }

    /**
     * @internal the meaning of the names, for the renderer
     */
    public function names(): Names
    {
        return new Names($this->fields, $this->variables);
    }

    /**
     * @param list<Field> $fields
     *
     * @return array<string, Field>
     */
    private static function fieldsByName(array $fields, Variables $variables): array
    {
        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidTemplate::because('a template has at most 64 fields');
        }

        $byName = [];

        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw InvalidTemplate::because(\sprintf('the field "%s" is declared twice', $field->name));
            }

            if ($variables->claims($field->name)) {
                throw InvalidTemplate::because(\sprintf('the field "%s" has the name of a variable', $field->name));
            }

            $byName[$field->name] = $field;
        }

        return $byName;
    }

    /**
     * @param string|array<array-key, string> $body by locale; PHP keeps a key of digits as an integer
     *
     * @return non-empty-array<string, string>
     */
    private static function bodies(string|array $body): array
    {
        if (\is_string($body)) {
            return [self::ANY_LOCALE => $body];
        }

        if ([] === $body || \count($body) > self::MAX_LOCALES) {
            throw InvalidTemplate::because('a template has 1 to 32 bodies');
        }

        $bodies = [];

        foreach ($body as $locale => $text) {
            $locale = (string) $locale;

            if (1 !== preg_match('/^[a-z]{2,3}(?:[_-][a-z0-9]{2,8}){0,2}$/Di', $locale)) {
                throw InvalidTemplate::because(\sprintf('"%s" is not a locale', $locale));
            }

            $normalized = strtolower(str_replace('-', '_', $locale));

            if (isset($bodies[$normalized])) {
                throw InvalidTemplate::because(\sprintf('the locale "%s" has two bodies', $locale));
            }

            $bodies[$normalized] = $text;
        }

        return $bodies;
    }

    /**
     * @param list<Node>  $nodes
     * @param list<Field> $repeating
     */
    private static function check(array $nodes, Names $names, array $repeating): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Value) {
                $kind = self::meaning($node->path, $node->line, $names, $repeating)[0];

                if (Names::ROWS === $kind) {
                    throw InvalidSyntax::at($node->line, \sprintf('the rows "%s" are written by "{{#each %1$s}}", not as a value', $node->path));
                }
            } elseif ($node instanceof Block) {
                self::checkBlock($node, $names, $repeating);
            } elseif ($node instanceof UjoDocument) {
                self::checkUjo($node->blocks, $names, $repeating, '');
            }
        }
    }

    /**
     * @param array<array-key, mixed> $data      the blocks of a UJO body, or the data of one
     * @param list<Field>             $repeating
     * @param string                  $block     the identifier of the block whose data it is, named by an error
     */
    private static function checkUjo(array $data, Names $names, array $repeating, string $block): void
    {
        foreach ($data as $value) {
            if ($value instanceof UjoBlock) {
                self::checkUjoBlock($value, $names, $repeating);
            } elseif ($value instanceof UjoText) {
                self::checkUjoText($value, $names, $repeating, $block);
            } elseif (\is_array($value)) {
                self::checkUjo($value, $names, $repeating, $block);
            }
        }
    }

    /**
     * @param list<Field> $repeating
     */
    private static function checkUjoBlock(UjoBlock $block, Names $names, array $repeating): void
    {
        if (null !== $block->kind) {
            try {
                $repeating = self::checkDirective($block->kind, $block->path, 1, $names, $repeating);
            } catch (InvalidSyntax $exception) {
                throw InvalidSyntax::at($exception->bodyLine, \sprintf('the block "%s": %s', $block->id, $exception->why));
            }
        }

        self::checkUjo($block->data, $names, $repeating, $block->id);
    }

    /**
     * @param list<Field> $repeating
     */
    private static function checkUjoText(UjoText $text, Names $names, array $repeating, string $block): void
    {
        try {
            self::check($text->nodes, $names, $repeating);
        } catch (InvalidSyntax $invalidSyntax) {
            throw InvalidSyntax::at($invalidSyntax->bodyLine, \sprintf('the block "%s": %s', $block, $invalidSyntax->why));
        }
    }

    /**
     * @param list<Field> $repeating
     */
    private static function checkBlock(Block $block, Names $names, array $repeating): void
    {
        self::check($block->body, $names, self::checkDirective($block->kind, $block->path, $block->line, $names, $repeating));
        self::check($block->otherwise, $names, $repeating);
    }

    /**
     * Checks the name of a condition or a repetition.
     *
     * @param list<Field> $repeating
     *
     * @return list<Field> the rows repeated inside it
     */
    private static function checkDirective(string $kind, string $path, int $line, Names $names, array $repeating): array
    {
        $field = self::meaning($path, $line, $names, $repeating)[1];

        if ('each' !== $kind) {
            return $repeating;
        }

        if (null === $field || !$field->isRows()) {
            throw InvalidSyntax::at($line, \sprintf('"{{#each %s}}" repeats only rows', $path));
        }

        if (\in_array($field, $repeating, true)) {
            throw InvalidSyntax::at($line, \sprintf('"{{#each %s}}" stands inside itself', $path));
        }

        return [...$repeating, $field];
    }

    /**
     * @param list<Field> $repeating
     *
     * @return array{0: string, 1: ?Field, 2: int}
     */
    private static function meaning(string $path, int $line, Names $names, array $repeating): array
    {
        $meaning = $names->resolve($path, $repeating);

        if (Names::VARIABLE === $meaning[0] && !$names->knows($path)) {
            throw InvalidSyntax::at($line, \sprintf('"%s" is neither a field nor a variable of the template', $path));
        }

        return $meaning;
    }

    private static function text(string $text, int $min, int $max, string $what): string
    {
        $text = trim($text);

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidTemplate::because($what.' is not UTF-8');
        }

        $length = mb_strlen($text, 'UTF-8');

        if ($length < $min || $length > $max) {
            throw InvalidTemplate::because(\sprintf('%s is not %d to %d characters', $what, $min, $max));
        }

        return $text;
    }

    /**
     * @param list<string> $guides
     *
     * @return list<string>
     */
    private static function guides(array $guides): array
    {
        if (\count($guides) > self::MAX_GUIDES) {
            throw InvalidTemplate::because('a template has at most 20 guiding questions');
        }

        return array_map(static fn (string $guide): string => self::text($guide, 1, self::MAX_GUIDE_LENGTH, 'a guiding question'), $guides);
    }
}
