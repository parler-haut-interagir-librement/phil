<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application\Contract;

use Phil\QaBundle\Domain\Enum\QaAction;

/**
 * Who asks, answers and votes in a section, and who moderates it. The application implements it from its own roles,
 * groups or trust levels, and names the service in `phil_qa.policy`.
 */
interface QaPolicyInterface
{
    /**
     * Null to allow the member the action in the section, or the reason shown when it is refused.
     */
    public function refusal(QaAction $action, string $member, string $section): ?string;

    /**
     * Whether the member moderates the section: edits and deletes any post, closes and reopens, accepts in the
     * author's stead.
     */
    public function moderates(string $member, string $section): bool;
}
