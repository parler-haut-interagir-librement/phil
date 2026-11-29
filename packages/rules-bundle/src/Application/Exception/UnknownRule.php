<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Exception;

use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;
use RuntimeException;

/**
 * No rule is stored under this name.
 */
final class UnknownRule extends RuntimeException implements RulesBundleExceptionInterface
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No rule is stored under the name "%s".', InvalidNamedRule::shown($name)));
    }
}
