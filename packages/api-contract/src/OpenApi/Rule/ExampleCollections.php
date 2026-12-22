<?php

declare(strict_types=1);

namespace Phil\ApiContract\OpenApi\Rule;

use Generator;
use Override;
use Phil\ApiContract\Contract\OpenApiRule;
use Phil\ApiContract\OpenApi\Finding;
use Phil\ApiContract\OpenApi\OpenApiDocument;
use Phil\ApiContract\OpenApi\RuleLevel;
use Phil\ApiContract\OpenApi\Severity;

/**
 * Every collection in the examples of a body, a parameter or a schema is shown with an element by one of them.
 *
 * An example whose list is empty says nothing of the shape of its elements: a reviewer comparing two versions of the
 * contract cannot see whether they changed. Another example of the same body that fills the list is enough. An empty
 * value whose schema is `type: object` is the object `{}`, which a decoded document holds as an empty array too, and
 * is not reported.
 */
final readonly class ExampleCollections implements OpenApiRule
{
    public const string ID = 'example-collections';

    /**
     * Stands for any index of a list in the shape of a collection; a JSON Pointer token never holds it raw.
     */
    private const string ANY_INDEX = "/\0";

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function level(): RuleLevel
    {
        return RuleLevel::Strict;
    }

    #[Override]
    public function severity(): Severity
    {
        return Severity::Warning;
    }

    #[Override]
    public function description(): string
    {
        return 'Every collection in the examples is shown with an element by at least one of them.';
    }

    #[Override]
    public function check(OpenApiDocument $document): iterable
    {
        foreach ($document->nodes() as $pointer => $node) {
            // In a map of properties, `example` and `examples` are the names of properties.
            if (str_ends_with($pointer, '/properties')) {
                continue;
            }

            $schema = \array_key_exists('schema', $node) ? $node['schema'] : $node;
            $shown = [];
            $empty = [];

            foreach ($this->examplesOf($document, $node, $pointer) as $location => $value) {
                self::collect($document, $value, $schema, $location, '', $shown, $empty);
            }

            foreach (array_diff_key($empty, array_flip($shown)) as $location) {
                yield Finding::of($this, $location, 'No example shows an element of this collection: it is empty in each of them.');
            }
        }
    }

    /**
     * The values of the node's `example`, of its map of example objects, or of a schema's list of `examples`, keyed by
     * their JSON Pointer.
     *
     * @param array<array-key, mixed> $node
     *
     * @return Generator<string, mixed>
     */
    private function examplesOf(OpenApiDocument $document, array $node, string $pointer): Generator
    {
        if (\array_key_exists('example', $node)) {
            yield $pointer.'/example' => $node['example'];
        }

        $examples = $node['examples'] ?? null;

        if (!\is_array($examples)) {
            return;
        }

        $schemaList = array_is_list($examples);

        foreach ($examples as $name => $example) {
            if ($schemaList) {
                yield $pointer.OpenApiDocument::pointer('examples', $name) => $example;

                continue;
            }

            $example = $document->resolve($example);

            if (\is_array($example) && \array_key_exists('value', $example)) {
                yield $pointer.OpenApiDocument::pointer('examples', $name, 'value') => $example['value'];
            }
        }
    }

    /**
     * Notes, by the shape of its path, each collection the value shows with an element and the first place where it
     * is empty.
     *
     * @param list<string>          $shown
     * @param array<string, string> $empty
     */
    private static function collect(OpenApiDocument $document, mixed $value, mixed $schema, string $location, string $shape, array &$shown, array &$empty): void
    {
        if (!\is_array($value)) {
            return;
        }

        if (!array_is_list($value)) {
            foreach ($value as $name => $member) {
                $token = OpenApiDocument::pointer($name);
                self::collect($document, $member, $document->propertySchema($schema, (string) $name), $location.$token, $shape.$token, $shown, $empty);
            }

            return;
        }

        if ([] === $value) {
            if (!self::isObjectSchema($document->resolve($schema))) {
                $empty[$shape] ??= $location;
            }

            return;
        }

        $shown[] = $shape;
        $items = $document->itemSchema($schema);

        foreach ($value as $index => $item) {
            self::collect($document, $item, $items, $location.OpenApiDocument::pointer($index), $shape.self::ANY_INDEX, $shown, $empty);
        }
    }

    /**
     * Whether the schema describes an object and not a list: `type: object`, or a list of types with `object` and
     * without `array`, as OpenAPI 3.1 writes a nullable one.
     */
    private static function isObjectSchema(mixed $schema): bool
    {
        $types = \is_array($schema) ? (array) ($schema['type'] ?? null) : [];

        return \in_array('object', $types, true) && !\in_array('array', $types, true);
    }
}
