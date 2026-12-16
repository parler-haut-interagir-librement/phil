<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Internal;

use JsonException;
use Phil\ExternalEntitlements\Exception\InvalidPayload;

/**
 * A platform document read as a JSON object, its size bounded before it is parsed.
 *
 * @internal
 */
final class Json
{
    /** A page of 500 Patreon members weighs well under 1 MiB; 4 MiB leaves room without letting a body fill memory. */
    public const int MAX_BYTES = 4 * 1024 * 1024;

    /** JSON:API nests a resource four levels down; 32 is ample, and stops a document of brackets before it recurses. */
    private const int DEPTH = 32;

    /**
     * @return array<array-key, mixed>
     */
    public static function object(string $json): array
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidPayload::at('', \sprintf('longer than %d bytes', self::MAX_BYTES));
        }

        try {
            $document = json_decode($json, true, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidPayload::at('', 'not JSON');
        }

        if (!\is_array($document) || array_is_list($document)) {
            throw InvalidPayload::at('', 'not a JSON object');
        }

        return $document;
    }
}
