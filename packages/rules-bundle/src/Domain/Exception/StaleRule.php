<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A change made on a revision of a named rule that is no longer the stored one: someone defined, revised or removed the
 * rule in between. The caller reads the rule again and decides; nothing is overwritten.
 */
final class StaleRule extends RuntimeException implements RulesBundleExceptionInterface
{
    public static function expected(string $name, int $expected, int $stored): self
    {
        return new self(\sprintf('The rule "%s" is at revision %d, not %d: read it again before changing it.', $name, $stored, $expected));
    }

    public static function concurrent(string $name, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The rule "%s" was changed by another request: read it again before changing it.', $name), 0, $previous);
    }
}
