<?php

declare(strict_types=1);

namespace Phil\CustomFields\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A field, a relation, a field set or a kit that the library refuses to build: a key or an option out of bounds, a
 * default the field would refuse, two fields with one key, a formula that does not parse, reads an unknown or
 * unreadable field, depends on itself or would show a field to people who may not see it, a condition at fault in the
 * same ways.
 *
 * `field` names the field at fault and `kit` the kit that brought it, when there is one, so that a settings page shows
 * the error beside them.
 */
final class InvalidDefinition extends InvalidArgumentException implements CustomFieldsExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?string $field = null,
        public readonly ?string $kit = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function because(string $reason, ?string $field = null, ?string $kit = null, ?Throwable $previous = null): self
    {
        return new self($reason, $field, $kit, $previous);
    }
}
