<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Exception;

use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;
use RuntimeException;
use Throwable;

/**
 * A stored rule that its scope no longer accepts: a condition type it names was unregistered, an operand schema
 * changed, a bound was lowered, or its scope is no longer declared. It is never evaluated; `phil:rules:list --broken`
 * lists such rules, and defining the rule again mends it.
 */
final class BrokenRule extends RuntimeException implements RulesBundleExceptionInterface
{
    public static function of(string $name, Throwable $cause): self
    {
        return new self(\sprintf('The stored rule "%s" is no longer valid in its scope: %s', $name, $cause->getMessage()), 0, $cause);
    }
}
