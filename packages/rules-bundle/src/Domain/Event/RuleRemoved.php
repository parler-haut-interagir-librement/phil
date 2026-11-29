<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Event;

/**
 * A named rule was removed. Whatever still names it now reads `UnknownRule`, and the voter refuses.
 */
final readonly class RuleRemoved
{
    public function __construct(
        public string $name,
        public string $scope,
        public int $revision,
    ) {
    }
}
