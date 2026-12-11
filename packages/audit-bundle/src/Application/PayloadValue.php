<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application;

use BackedEnum;
use DateTimeInterface;
use Phil\AuditBundle\Application\Contract\Auditable;
use Stringable;
use UnitEnum;

/**
 * A value of the application as a payload holds it, for the rows the bundle writes from what it observes.
 */
final class PayloadValue
{
    /**
     * An instant to the microsecond with its offset, an enumeration by its value or name, an `Auditable` record by its
     * subject (`type:id`), a list or a map in JSON; `null`, and any other object, which the trail cannot name without
     * guessing, as `null`.
     */
    public static function of(mixed $value): bool|float|int|string|null
    {
        return match (true) {
            \is_scalar($value) => $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d\TH:i:s.uP'),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Auditable => \sprintf('%s:%s', $value->auditSubject()->type, $value->auditSubject()->id),
            $value instanceof Stringable => (string) $value,
            \is_array($value) => json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            default => null,
        };
    }
}
