<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\PlanOperation;

/**
 * Ada may do everything but in the languages refused; a reviewer verifies what they answer for.
 */
final class Rights implements ExpiryAccess
{
    /** @var list<string> the languages, or the questions about a plan, answered no */
    public array $refused = [];

    /** @var list<string> each question asked */
    public array $asked = [];

    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        $this->asked[] = 'verify '.$publication->locale->value;

        return ('ada' === $actor || $actor === $reviewer) && !\in_array($publication->locale->value, $this->refused, true);
    }

    /**
     * Bob may name who answers for a content, and nothing else.
     */
    #[Override]
    public function mayPlan(string $actor, Publication $publication, PlanOperation $operation, ?string $action, ?string $target): bool
    {
        $question = implode(' ', array_filter([$operation->value, $publication->locale->value, $action, $target], is_string(...)));
        $this->asked[] = $question;

        return ('ada' === $actor || ('bob' === $actor && PlanOperation::Assign === $operation)) && !\in_array($question, $this->refused, true) && !\in_array($publication->locale->value, $this->refused, true);
    }
}
