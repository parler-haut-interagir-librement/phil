<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Infrastructure\Rules;

use Override;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * Symfony's ExpressionLanguage with `min()`, `max()` and `count()` alone. Its `constant()` and `enum()` read any constant
 * of the application, a secret included, and the staff who write a rule learn it one yes or no at a time.
 */
final class RuleLanguage extends ExpressionLanguage
{
    #[Override]
    protected function registerFunctions(): void
    {
        foreach (['min', 'max', 'count'] as $function) {
            $this->addFunction(ExpressionFunction::fromPhp($function));
        }
    }
}
