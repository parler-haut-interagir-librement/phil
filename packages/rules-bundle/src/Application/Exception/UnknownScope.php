<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Exception;

use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;
use RuntimeException;

/**
 * A scope the configuration does not declare under `phil_rules.scopes`.
 */
final class UnknownScope extends RuntimeException implements RulesBundleExceptionInterface
{
    /**
     * @param list<string> $known
     */
    public static function named(string $scope, array $known): self
    {
        return new self(\sprintf(
            'The scope "%s" is not declared; the scopes are: %s.',
            InvalidNamedRule::shown($scope),
            [] === $known ? 'none' : implode(', ', $known),
        ));
    }
}
