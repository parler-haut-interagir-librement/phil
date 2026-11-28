<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Check;

/**
 * One finding of the graph checker: its kind, the nodes it concerns in the order of the story, and, for a condition,
 * the choice that holds it and the variable or node it reads.
 */
final readonly class Finding
{
    /**
     * @param list<string> $nodes
     */
    public function __construct(
        public FindingKind $kind,
        public array $nodes = [],
        public ?string $choice = null,
        public ?string $subject = null,
    ) {
    }

    public function severity(): Severity
    {
        return $this->kind->severity();
    }

    /**
     * @return array{kind: string, severity: string, nodes: list<string>, choice: ?string, subject: ?string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'severity' => $this->kind->severity()->value,
            'nodes' => $this->nodes,
            'choice' => $this->choice,
            'subject' => $this->subject,
        ];
    }
}
