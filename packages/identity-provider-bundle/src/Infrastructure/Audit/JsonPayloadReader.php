<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Audit;

use Override;
use Phil\AuditBundle\Application\Contract\PayloadReader;
use Phil\AuditBundle\Domain\Chain\AuditRow;

/**
 * The reader {@see AuditBundleActivityLog} falls back on when the application gives none: the payload read as a flat
 * JSON object, the encoding most canonical serializers write. The bundle's own events are flat, so a payload in any
 * other encoding, nested, or past the size of an event is not one of them and comes without fields.
 */
final readonly class JsonPayloadReader implements PayloadReader
{
    /** Far above an event of the bundle — a few identifiers —, low enough that a hostile row costs nothing to skip. */
    public const int MAX_BYTES = 4096;

    /** An object of scalars: one level for the object, one for its values. */
    private const int DEPTH = 2;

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
