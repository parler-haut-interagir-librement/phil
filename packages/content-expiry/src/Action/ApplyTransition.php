<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Internal\Text;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applies a transition of a workflow of the application whose subject is a `Publication` — `archive` —, under its
 * guards.
 */
final readonly class ApplyTransition implements ExpiryAction
{
    private string $name;

    /**
     * @param string $donePlace the place where the transition leads: a content already there is left alone
     */
    public function __construct(
        private WorkflowInterface $workflow,
        private string $transition,
        private string $donePlace,
        string $name = 'archive',
        private bool $hides = true,
    ) {
        $this->name = Text::action($name);
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function hides(): bool
    {
        return $this->hides;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        if ($this->workflow->getMarking($publication)->has($this->donePlace)) {
            return;
        }

        if (!$this->workflow->can($publication, $this->transition)) {
            throw ActionRefused::because(\sprintf('The workflow "%s" does not allow "%s" on %s.', $this->workflow->getName(), $this->transition, Text::name($publication)));
        }

        $this->workflow->apply($publication, $this->transition);
    }
}
