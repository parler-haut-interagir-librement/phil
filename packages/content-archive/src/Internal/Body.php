<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use JsonException;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Ujo;

/**
 * The UJO document of a field, which holds it as an array or as its JSON.
 *
 * @internal
 */
final class Body
{
    /**
     * The document, or null when the field is empty.
     *
     * @throws UjoException when the field holds something else
     */
    public static function read(mixed $value, Ujo $ujo): ?Document
    {
        if (null === $value || '' === $value || [] === $value) {
            return null;
        }

        return \is_array($value) ? $ujo->normalize(Document::fromArray($value)) : $ujo->decode(\is_string($value) ? $value : 'false');
    }

    /**
     * The document in the form the field had: as JSON when it was a text, as an array otherwise.
     *
     * @return array<string, mixed>|string
     *
     * @throws JsonException
     */
    public static function write(Document $document, mixed $before): array|string
    {
        return \is_string($before)
            ? json_encode($document->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION)
            : $document->toArray();
    }
}
