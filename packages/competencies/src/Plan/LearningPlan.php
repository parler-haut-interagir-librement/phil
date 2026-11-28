<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use DateTimeImmutable;
use Phil\Competencies\Exception\InvalidPlan;
use Phil\Competencies\Text;

/**
 * The plan of one person: the framework it reads, from 1 to 500 targets, the template it was made from, if any, and the
 * instant it is due, if any. A plan is a value: adding or removing a target gives another plan.
 */
final readonly class LearningPlan
{
    /** @var list<Target> */
    public array $targets;

    /**
     * @param list<Target> $targets
     */
    public function __construct(
        public string $id,
        public string $learnerId,
        public string $frameworkId,
        array $targets,
        public ?string $templateId = null,
        public ?DateTimeImmutable $dueAt = null,
    ) {
        foreach (['plan' => $id, 'learner' => $learnerId, 'framework' => $frameworkId, 'template' => $templateId] as $what => $identifier) {
            $problem = null === $identifier ? null : Text::identifierProblem($identifier);

            if (null !== $problem) {
                throw InvalidPlan::because(\sprintf('the identifier of the %s %s', $what, $problem));
            }
        }

        $this->targets = Targets::checked($targets);
    }

    /**
     * A plan for one person with the targets of a template.
     */
    public static function fromTemplate(LearningPlanTemplate $template, string $id, string $learnerId, ?DateTimeImmutable $dueAt = null): self
    {
        return new self($id, $learnerId, $template->frameworkId, $template->targets, $template->id, $dueAt);
    }

    /**
     * The plan with this target, in place of the one on the same competency, or added last.
     */
    public function withTarget(Target $target): self
    {
        $targets = $this->targets;
        $replaced = false;

        foreach ($targets as $index => $existing) {
            if ($existing->competencyId === $target->competencyId) {
                $targets[$index] = $target;
                $replaced = true;
            }
        }

        if (!$replaced) {
            $targets[] = $target;
        }

        return new self($this->id, $this->learnerId, $this->frameworkId, $targets, $this->templateId, $this->dueAt);
    }

    /**
     * The plan without the target on this competency.
     *
     * @throws InvalidPlan when it is the plan's last target
     */
    public function withoutTarget(string $competencyId): self
    {
        $targets = array_values(array_filter($this->targets, static fn (Target $target): bool => $target->competencyId !== $competencyId));

        return new self($this->id, $this->learnerId, $this->frameworkId, $targets, $this->templateId, $this->dueAt);
    }

    public function withDueAt(?DateTimeImmutable $dueAt): self
    {
        return new self($this->id, $this->learnerId, $this->frameworkId, $this->targets, $this->templateId, $dueAt);
    }
}
