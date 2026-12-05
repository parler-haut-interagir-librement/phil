<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Contract;

use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;

/**
 * Who may suggest an edit and who may review one: the application's own rule — a trust level, a role, the author of the
 * content. The library has no default, so nothing is opened by mistake. A member never reviews their own suggestion,
 * whatever the policy says.
 */
interface SuggestionPolicyInterface
{
    public function maySuggest(string $member, Target $target): bool;

    public function mayReview(string $member, Suggestion $suggestion): bool;
}
