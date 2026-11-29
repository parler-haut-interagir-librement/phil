<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Exception;

use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;
use RuntimeException;

/**
 * A rule defined again under its name in another scope. A name keeps the scope it was first defined in, so that what
 * reads it always gets the facts it expects; remove the rule first to move the name.
 */
final class RuleScopeMismatch extends RuntimeException implements RulesBundleExceptionInterface
{
    public static function of(string $name, string $stored, string $given): self
    {
        return new self(\sprintf('The rule "%s" belongs to the scope "%s", not "%s".', $name, $stored, $given));
    }
}
