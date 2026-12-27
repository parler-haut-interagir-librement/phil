<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\ContentModel;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Ujo;

/**
 * The editorial form of a value, as one text: two values with the same form read the same. The keys of maps are sorted,
 * `1.0` is `1`, null is an absent field, and a UJO document loses the identifiers of its blocks, its time and its version.
 *
 * @internal
 */
final readonly class Canonical
{
    public function __construct(
        private Ujo $ujo,
    ) {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function field(ContentModel $model, array $fields, string $name): string
    {
        $value = $fields[$name] ?? null;

        if ($name === $model->body) {
            try {
                $document = Body::read($value, $this->ujo);
                $value = !$document instanceof Document || $document->isEmpty() ? null : array_map(self::withoutIdentifier(...), $document->toArray()['blocks']);
            } catch (UjoException) {
                // Not a document: compared as it is.
            }
        }

        return json_encode(self::sorted($value), \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    private static function withoutIdentifier(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (isset($value['id'], $value['type'], $value['data']) && \is_array($value['data'])) {
            unset($value['id']);
        }

        return array_map(self::withoutIdentifier(...), $value);
    }

    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::sorted(...), $value);
    }
}
