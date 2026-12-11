<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Audit;

use Override;
use Phil\AuditBundle\Application\Contract\PayloadReader;
use Phil\AuditBundle\Domain\Chain\AuditRow;

/**
 * The reader {@see AuditBundleActivityLog} falls back on when the application gives none: the payload read as a JSON
 * object, the encoding most canonical serializers write, its scalar fields by name. The bundle's own events are flat:
 * a nested value is left out, and a payload in another encoding, nested deeper, or past the size of an event comes
 * without fields.
 */
final readonly class JsonPayloadReader implements PayloadReader
{
    /** Far above an event of the bundle — a few identifiers —, low enough that a hostile row costs nothing to skip. */
    public const int MAX_BYTES = 4096;

    /** The object, its values, and one level under them for the nested values left out. */
    private const int DEPTH = 3;

    #[Override]
    public function fields(AuditRow $row): ?array
    {
        if (\strlen($row->payload) > self::MAX_BYTES) {
            return null;
        }

        $fields = json_decode($row->payload, true, self::DEPTH);

        if (!\is_array($fields) || ([] !== $fields && array_is_list($fields))) {
            return null;
        }

        $read = [];

        foreach ($fields as $name => $value) {
            if (\is_string($name) && (null === $value || \is_scalar($value))) {
                $read[$name] = $value;
            }
        }

        return $read;
    }
}
