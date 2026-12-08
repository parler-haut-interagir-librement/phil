<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Tests\Unit\Fixture;

use Override;
use Phil\RouteAccessCheck\AccessRule;
use Phil\RouteAccessCheck\AnalysedRoute;
use Phil\RouteAccessCheck\Contract\AccessRuleDetector;
use Phil\RouteAccessCheck\Contract\ConfigurationReview;
use Phil\RouteAccessCheck\Contract\RuleInventory;

/**
 * Rules given by route name, declared rules and warnings about the configuration.
 */
final readonly class StubDetector implements AccessRuleDetector, RuleInventory, ConfigurationReview
{
    /**
     * @param array<string, list<AccessRule>> $rules
     * @param array<string, string>           $declared
     * @param list<string>                    $warnings
     */
    public function __construct(
        private array $rules,
        private array $declared = [],
        private array $warnings = [],
    ) {
    }

    #[Override]
    public function detect(AnalysedRoute $route): iterable
    {
        yield from $this->rules[$route->name] ?? [];
    }

    #[Override]
    public function declaredRules(): array
    {
        return $this->declared;
    }

    #[Override]
    public function configurationWarnings(): array
    {
        return $this->warnings;
    }
}
