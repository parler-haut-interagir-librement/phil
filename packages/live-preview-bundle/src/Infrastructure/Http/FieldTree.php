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

            $tree = self::put($tree, self::path($pair[0]), $pair[1]);
        }

        return $tree;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function path(string $name): array
    {
        if (1 !== preg_match('/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/D', $name, $matches)) {
            throw InvalidPreview::because('The name of a field is not one a form gives.');
        }

        $path = [strtr($matches[1], '. ', '__')];

        if ('' !== $matches[2]) {
            $path = [...$path, ...explode('][', substr($matches[2], 1, -1))];
        }

        if (\count($path) > self::MAX_DEPTH) {
            throw InvalidPreview::because(\sprintf('The name of a field has %d levels at most.', self::MAX_DEPTH));
        }

        return $path;
    }

    /**
     * @param array<array-key, mixed> $tree
     * @param non-empty-list<string>  $path
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidPreview when the value goes after the highest number a list can have
     */
    private static function put(array $tree, array $path, string $value): array
    {
        $key = $path[0];
        $rest = \array_slice($path, 1);
        $child = '' === $key ? null : $tree[$key] ?? null;
        $child = [] === $rest ? $value : self::put(\is_array($child) ? $child : [], $rest, $value);

        if ('' === $key) {
            if (\array_key_exists(\PHP_INT_MAX, $tree)) {
                throw InvalidPreview::because('The number of a field is too high.');
            }

            $tree[] = $child;
        } else {
            $tree[$key] = $child;
        }

        return $tree;
    }
}
