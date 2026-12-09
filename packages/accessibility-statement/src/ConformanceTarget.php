<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatement;

use Phil\AccessibilityCheck\ConformanceLevel;
use Phil\AccessibilityCheck\SuccessCriterion;
use Phil\AccessibilityStatement\Exception\InvalidStatement;

/**
 * What a statement claims to measure the content against: a version of WCAG and a conformance level, such as
 * WCAG 2.2 AA — the criteria of that version at that level and below —, and the standard that imposes it, when one
 * does. A target weaker than the one its standard requires is refused.
 */
final readonly class ConformanceTarget
{
    public function __construct(
        public Standard $standard = Standard::Wcag22,
        public ConformanceLevel $level = ConformanceLevel::AA,
        public ?Framework $framework = null,
    ) {
        if ($framework instanceof Framework && !$this->meets($framework->requiredTarget())) {
            throw InvalidStatement::because('framework_target', \sprintf('%s requires %s or more; got %s.', $framework->title(), $framework->requiredTarget()->describe(), $this->describe()));
        }
    }

    /**
     * Whether the target is at least as strong as the other: a version and a level each the same or higher.
     */
    public function meets(self $floor): bool
    {
        return $this->standard->isAtLeast($floor->standard)
            && array_search($this->level, ConformanceLevel::cases(), true) >= array_search($floor->level, ConformanceLevel::cases(), true);
    }

    /**
     * Whether the success criterion is one the target measures.
     */
    public function covers(SuccessCriterion $criterion): bool
    {
        $levels = match ($this->level) {
            ConformanceLevel::A => [ConformanceLevel::A],
            ConformanceLevel::AA => [ConformanceLevel::A, ConformanceLevel::AA],
            ConformanceLevel::AAA => [ConformanceLevel::A, ConformanceLevel::AA, ConformanceLevel::AAA],
        };

        return $this->standard->includes($criterion) && \in_array($criterion->level(), $levels, true);
    }

    /**
     * The success criteria the target measures, in the order of their numbers.
     *
     * @return list<SuccessCriterion>
     */
    public function criteria(): array
    {
        return array_values(array_filter(SuccessCriterion::cases(), $this->covers(...)));
    }

    /**
     * The target, read by a person: `WCAG 2.2 AA`.
     */
    public function describe(): string
    {
        return $this->standard->title().' '.$this->level->value;
    }
}
