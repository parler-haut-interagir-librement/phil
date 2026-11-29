<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Exception;

use LogicException;
use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;

/**
 * Two fact providers gave the same fact in one scope: which value a rule reads would depend on the order of the tags.
 */
final class ConflictingFact extends LogicException implements RulesBundleExceptionInterface
{
    public static function named(string $fact, string $scope): self
    {
        return new self(\sprintf('Two fact providers give the fact "%s" in the scope "%s"; one fact has one provider.', $fact, $scope));
    }
}
