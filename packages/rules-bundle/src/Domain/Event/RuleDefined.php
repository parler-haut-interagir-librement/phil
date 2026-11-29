<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Event;

/**
 * A named rule was stored for the first time, or stored with a new definition or label. It carries identifiers only:
 * a listener that needs the definition reads the rule by its name.
 */
final readonly class RuleDefined
{
    public function __construct(
        public string $name,
        public string $scope,
        public int $revision,
        public string $fingerprint,
    ) {
    }
}
