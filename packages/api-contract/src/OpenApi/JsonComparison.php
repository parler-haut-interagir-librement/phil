<?php

declare(strict_types=1);

namespace Phil\ApiContract\OpenApi;

/**
 * Where two JSON values differ, read with the schema that describes them: two responses, or a response and the
 * example of the document.
 *
 * A collection is ordered: the same rooms in another order differ, as the ranks of a leaderboard would. A schema of
 * `type: array` marked `x-unordered: true` declares a collection without order, compared as a multiset: the same
 * items in any order are equal, an item added, removed or changed is a difference of the whole collection. The
 * members of an object are compared by name, in any order, as JSON says; numbers by value, `1` and `1.0` alike.
 */
final readonly class JsonComparison
{
    public const string UNORDERED = 'x-unordered';

    public function __construct(private OpenApiDocument $document)
    {
    }

    /**
     * The JSON Pointers, into the values, of their differences; an empty list when they are equal.
     *
     * @param mixed $schema the schema of both values, or a local reference to it; `null` when there is none
     *
     * @return list<string>
     */
    public function differences(mixed $expected, mixed $actual, mixed $schema = null): array
    {
        $differences = [];
        $this->compare($expected, $actual, $schema, '', $differences);

        return $differences;
    }

    /**
     * @param list<string> $differences
     */
    private function compare(mixed $expected, mixed $actual, mixed $schema, string $pointer, array &$differences): void
    {
        if (!\is_array($expected) || !\is_array($actual)) {
            if (!$this->sameScalar($expected, $actual)) {
                $differences[] = $pointer;
            }

            return;
        }

        if (array_is_list($expected) && array_is_list($actual)) {
            $this->compareLists($expected, $actual, $schema, $pointer, $differences);
        } elseif (array_is_list($expected) || array_is_list($actual)) {
            $differences[] = $pointer;
        } else {
            $this->compareObjects($expected, $actual, $schema, $pointer, $differences);
        }
    }

    /**
     * @param list<mixed>  $expected
     * @param list<mixed>  $actual
     * @param list<string> $differences
     */
    private function compareLists(array $expected, array $actual, mixed $schema, string $pointer, array &$differences): void
    {
        $items = $this->document->itemSchema($schema);
        $schema = $this->document->resolve($schema);

        if (\is_array($schema) && true === ($schema[self::UNORDERED] ?? null)) {
            if (!$this->sameMultiset($expected, $actual, $items)) {
                $differences[] = $pointer;
            }

            return;
        }

        foreach (array_keys($expected + $actual) as $index) {
            if (!\array_key_exists($index, $expected) || !\array_key_exists($index, $actual)) {
                $differences[] = $pointer.OpenApiDocument::pointer($index);
            } else {
                $this->compare($expected[$index], $actual[$index], $items, $pointer.OpenApiDocument::pointer($index), $differences);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     * @param list<string>            $differences
     */
    private function compareObjects(array $expected, array $actual, mixed $schema, string $pointer, array &$differences): void
    {
        foreach ($expected + $actual as $name => $unused) {
            $at = $pointer.OpenApiDocument::pointer($name);

            if (!\array_key_exists($name, $expected) || !\array_key_exists($name, $actual)) {
                $differences[] = $at;
            } else {
                $this->compare($expected[$name], $actual[$name], $this->document->propertySchema($schema, (string) $name), $at, $differences);
            }
        }
    }

    /**
     * Whether each item is matched by an equal one of the other list, each used once.
     *
     * @param list<mixed> $expected
     * @param list<mixed> $actual
     */
    private function sameMultiset(array $expected, array $actual, mixed $items): bool
    {
        if (\count($expected) !== \count($actual)) {
            return false;
        }

        foreach ($expected as $item) {
            foreach ($actual as $index => $candidate) {
                if ([] === $this->differences($item, $candidate, $items)) {
                    unset($actual[$index]);

                    continue 2;
                }
            }

            return false;
        }

        return true;
    }

    private function sameScalar(mixed $expected, mixed $actual): bool
    {
        if ((\is_int($expected) || \is_float($expected)) && (\is_int($actual) || \is_float($actual))) {
            return (float) $expected === (float) $actual;
        }

        return $expected === $actual;
    }
}
