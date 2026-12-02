<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Fixture;

use Override;
use Phil\QaBundle\Application\Contract\QaPolicyInterface;
use Phil\QaBundle\Domain\Enum\QaAction;

/**
 * "mod" moderates every section; "muted" is refused every action; nobody asks in the section "locked".
 */
final class SectionPolicy implements QaPolicyInterface
{
    #[Override]
    public function refusal(QaAction $action, string $member, string $section): ?string
    {
        if ('muted' === $member) {
            return 'The member is muted: no '.$action->value.'.';
        }

        if ('locked' === $section && QaAction::Ask === $action) {
            return 'The section takes no questions.';
        }

        return null;
    }

    #[Override]
    public function moderates(string $member, string $section): bool
    {
        return 'mod' === $member;
    }
}
