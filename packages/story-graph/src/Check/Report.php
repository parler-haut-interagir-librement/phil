<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Check;

/**
 * The findings of one check of a story, errors first, then warnings, then notices, each in the order of the story.
 */
final readonly class Report
{
    /** @var list<Finding> */
    public array $findings;

    /**
     * @param list<Finding> $findings
     */
    public function __construct(array $findings)
    {
        $order = array_flip([Severity::Error->value, Severity::Warning->value, Severity::Notice->value]);
        $sorted = $findings;
        usort($sorted, static fn (Finding $a, Finding $b): int => $order[$a->severity()->value] <=> $order[$b->severity()->value]);
        $this->findings = $sorted;
    }

    public function hasErrors(): bool
    {
        return [] !== $this->of(Severity::Error);
    }

    public function isClean(): bool
    {
        return [] === $this->findings;
    }

    /**
     * @return list<Finding>
     */
    public function of(Severity $severity): array
    {
        return array_values(array_filter($this->findings, static fn (Finding $finding): bool => $finding->severity() === $severity));
    }

    /**
     * @return list<Finding>
     */
    public function ofKind(FindingKind $kind): array
    {
        return array_values(array_filter($this->findings, static fn (Finding $finding): bool => $finding->kind === $kind));
    }
}
