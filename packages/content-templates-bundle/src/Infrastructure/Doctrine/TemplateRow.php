<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Doctrine;

use JsonException;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\Variables;

/**
 * A template as a row of the templates table and back. A row is read through `Template::of()`, which checks it whole
 * again: a rule tightened since it was saved reaches it.
 *
 * @phpstan-type Row array{id: string, purpose: string, scope_key: string, scope_type: ?string, scope_id: ?string, label: string, format: string, description: string, bodies: string, fields: string, guides: string, variables: string}
 */
final class TemplateRow
{
    private const int JSON_FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR;

    /** The fields nest deepest, four arrays: the list, a field, its columns, a column. */
    private const int JSON_DEPTH = 8;

    private function __construct()
    {
    }

    /**
     * @return Row
     */
    public static function of(Template $template): array
    {
        $bodies = [];

        foreach ($template->locales() as $locale) {
            $bodies[$locale] = $template->body($locale);
        }

        return [
            'id' => $template->id,
            'purpose' => $template->purpose->value,
            'scope_key' => $template->scope->key(),
            'scope_type' => $template->scope->type,
            'scope_id' => $template->scope->id,
            'label' => $template->label,
            'format' => $template->format->value,
            'description' => $template->description,
            // A body for every locale is kept under the empty key, which JSON writes as an object like the others.
            'bodies' => json_encode((object) $bodies, self::JSON_FLAGS),
            // The public properties of a field — name, label, prompt, required, columns — are its stored form.
            'fields' => json_encode($template->fields(), self::JSON_FLAGS),
            'guides' => json_encode($template->guides, self::JSON_FLAGS),
            'variables' => json_encode((object) $template->variables->all(), self::JSON_FLAGS),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidTemplate when the row no longer makes a template
     * @throws InvalidSyntax   when a body no longer follows the syntax
     */
    public static function template(array $row): Template
    {
        /** @var Row $row */
        // Template::of() refuses a key that is no locale, digits included.
        /** @var array<string, string> $bodies */
        $bodies = array_map(self::text(...), self::decode($row['bodies']));
        $variables = Variables::none();

        if ([] === $bodies) {
            throw InvalidTemplate::because(\sprintf('the stored template "%s" has no body', $row['id']));
        }

        foreach (self::decode($row['variables']) as $path => $description) {
            $variables = $variables->with((string) $path, self::text($description));
        }

        $purpose = Purpose::tryFrom($row['purpose']);
        $format = Format::tryFrom($row['format']);

        if (!$purpose instanceof Purpose || !$format instanceof Format) {
            throw InvalidTemplate::because(\sprintf('the stored template "%s" has an unknown purpose or format', $row['id']));
        }

        return Template::of(
            $row['id'],
            $row['label'],
            $purpose,
            [Template::ANY_LOCALE] === array_keys($bodies) ? $bodies[Template::ANY_LOCALE] : $bodies,
            array_map(self::readField(...), self::listOf(self::decode($row['fields']))),
            null === $row['scope_type'] ? Scope::global() : Scope::container($row['scope_type'], (string) $row['scope_id']),
            $format,
            $row['description'],
            array_map(self::text(...), self::listOf(self::decode($row['guides']))),
            $variables,
        );
    }

    private static function readField(mixed $data): Field
    {
        if (!\is_array($data) || !\is_string($data['name'] ?? null) || !\is_string($data['label'] ?? null)) {
            throw InvalidTemplate::because('a stored field has no name or label');
        }

        $prompt = self::text($data['prompt'] ?? '');
        $required = true === ($data['required'] ?? false);
        $columns = array_map(self::readField(...), self::listOf($data['columns'] ?? []));

        return [] === $columns
            ? Field::text($data['name'], $data['label'], $prompt, $required)
            : Field::rows($data['name'], $data['label'], $columns, $prompt, $required);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, self::JSON_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidTemplate::because('a stored part of a template is not JSON, or nests too deep');
        }

        if (!\is_array($decoded)) {
            throw InvalidTemplate::because('a stored part of a template is not a list or an object');
        }

        return $decoded;
    }

    /**
     * @return list<mixed>
     */
    private static function listOf(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidTemplate::because('a stored list of a template is not a list');
        }

        return $value;
    }

    private static function text(mixed $value): string
    {
        if (!\is_string($value)) {
            throw InvalidTemplate::because('a stored text of a template is not a text');
        }

        return $value;
    }
}
