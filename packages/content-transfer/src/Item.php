<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * One item of the source site as it travels: a page, a media file, an author, a term.
 *
 * - Its fields are what the target site needs to build it again, as JSON can carry them: names of 1 to 100 ASCII
 *   characters (see `Identifier::field()`), values null, booleans, integers, finite floats, UTF-8 strings, and lists or
 *   maps of those, nested 16 deep at most. The library reads none of them, except to rewrite, in their strings, the
 *   addresses of the source site.
 * - Its references are the other items it points to, a thousand at most: the media of its body, its author, its terms,
 *   the pages it links. A reference given twice is kept once, in the order first given.
 * - Its address, if it has one, is its public address on the source site: the links that point to it are rewritten to
 *   its address on the target site. The package checks that it is on the source site.
 * - A media item carries its file.
 */
final readonly class Item
{
    public const int MAX_REFERENCES = 1000;

    public const int MAX_FIELD_DEPTH = 16;

    /**
     * @var list<ItemRef>
     */
    public array $references;

    /**
     * @var array<string, mixed>
     */
    public array $fields;

    /**
     * @param array<array-key, mixed> $fields
     * @param list<ItemRef>           $references
     */
    public function __construct(
        public ItemRef $ref,
        array $fields = [],
        array $references = [],
        public ?string $url = null,
        public ?MediaFile $file = null,
    ) {
        foreach ($fields as $name => $value) {
            Identifier::field((string) $name);
            self::checkValue($value, 0);
        }

        /** @var array<string, mixed> $fields every name checked */
        $this->fields = $fields;

        $unique = [];

        foreach ($references as $reference) {
            $unique[$reference->key()] = $reference;
        }

        if (\count($unique) > self::MAX_REFERENCES) {
            throw InvalidTransfer::because(\sprintf('An item points to %d other items at most.', self::MAX_REFERENCES));
        }

        $this->references = array_values($unique);
    }

    private static function checkValue(mixed $value, int $depth): void
    {
        if (\is_array($value)) {
            if ($depth >= self::MAX_FIELD_DEPTH) {
                throw InvalidTransfer::because(\sprintf('The value of a field nests %d lists or maps at most.', self::MAX_FIELD_DEPTH));
            }

            foreach ($value as $inner) {
                self::checkValue($inner, $depth + 1);
            }
        } elseif (\is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            throw InvalidTransfer::because('A string in a field is UTF-8.');
        } elseif (\is_float($value) && !is_finite($value)) {
            throw InvalidTransfer::because('A number in a field is finite.');
        } elseif (\is_object($value) || \is_resource($value)) {
            throw InvalidTransfer::because('A field holds null, a boolean, a number, a string, or a list or map of those.');
        }
    }
}
