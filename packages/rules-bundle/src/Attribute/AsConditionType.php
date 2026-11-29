<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Attribute;

use Attribute;

/**
 * Registers a `Phil\Rules\Type\ConditionType` service in the scopes named, or in every scope when none is: the
 * bundle tags it `phil_rules.condition_type` by autoconfiguration.
 *
 * ```php
 * #[AsConditionType(scopes: ['course.access'])]
 * final readonly class LessonCompleted implements ConditionType { … }
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsConditionType
{
    /**
     * @param list<string> $scopes the scopes, declared under `phil_rules.scopes`; none for every scope
     */
    public function __construct(
        public array $scopes = [],
    ) {
    }
}
