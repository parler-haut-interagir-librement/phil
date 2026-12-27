<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Http;

use Phil\LivePreviewBundle\Application\Exception\InvalidPreview;
use Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge;

/**
 * The input of a form, read from its pairs of name and value as PHP reads a submitted form: `a[b][]` is a list in `b`
 * in `a`. PHP itself drops the fields past `max_input_vars` without a word; here, too many are refused.
 */
final class FieldTree
{
    private const int MAX_DEPTH = 16;

    private function __construct()
    {
    }

    /**
     * @param mixed $pairs a list of `[name, value]`, two strings
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidPreview  when it is not such a list, or a name is nested too deep or leaves no number for the next one
     * @throws PreviewTooLarge when it holds more than `$maxFields` pairs
     */
    public static function fromPairs(mixed $pairs, int $maxFields): array
    {
        if (!\is_array($pairs) || !array_is_list($pairs)) {
            throw InvalidPreview::because('The fields are a list of names and values.');
        }

        if (\count($pairs) > $maxFields) {
            throw PreviewTooLarge::fields($maxFields);
        }

        $tree = [];

        foreach ($pairs as $pair) {
            if (!\is_array($pair) || !\is_string($pair[0] ?? null) || !\is_string($pair[1] ?? null)) {
                throw InvalidPreview::because('The fields are a list of names and values.');
            }

            self::put($tree, self::path($pair[0]), $pair[1]);
        }

        return $tree;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function path(string $name): array
    {
        // PHP drops the spaces before a name.
        if (1 !== preg_match('/^ *([^\[\]\x00 ][^\[\]\x00]*)((?:\[[^\[\]\x00]*\])*)$/D', $name, $matches)) {
            throw InvalidPreview::because('The name of a field is not one a form gives.');
        }

        $first = strtr($matches[1], '. ', '__');
        $path = '' === $matches[2] ? [$first] : [$first, ...explode('][', substr($matches[2], 1, -1))];

        if (\count($path) > self::MAX_DEPTH) {
            throw InvalidPreview::because(\sprintf('The name of a field has %d levels at most.', self::MAX_DEPTH));
        }

        return $path;
    }

    /**
     * Written through a reference: a copy of the tree for each field would cost the square of their number.
     *
     * @param array<array-key, mixed> $tree
     * @param non-empty-list<string>  $path
     *
     * @throws InvalidPreview when the value goes after the highest number a list can have
     */
    private static function put(array &$tree, array $path, string $value): void
    {
        $node = &$tree;

        foreach ($path as $key) {
            if (!\is_array($node)) {
                $node = [];
            }

            if ('' === $key) {
                if (\array_key_exists(\PHP_INT_MAX, $node)) {
                    throw InvalidPreview::because('The number of a field is too high.');
                }

                $node[] = null;
                $key = array_key_last($node);
            }

            $node = &$node[$key];
        }

        $node = $value;
    }
}
