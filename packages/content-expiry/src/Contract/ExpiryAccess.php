<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use Phil\ContentBundle\Application\Publication\Publication;

/**
 * Who may do what, asked for each content and each language. The application always writes it.
 */
interface ExpiryAccess
{
    /**
     * Whether the person may attest that the content is still right; `$reviewer` answers for it, when someone does.
     */
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool;

    /**
     * Whether the person may do this to the plans of the content. An embargo publishes it at its end, and an expiry applies
     * its action, with nobody signed in then: ask for the right to publish, or to delete when the action is a trash.
     *
     * @param string|null $action the name of the action set, for `Expire`, or given up, for `Keep`
     * @param string|null $target what that action was given, such as a section; nothing else checks that the person may use it
     */
    public function mayPlan(string $actor, Publication $publication, PlanOperation $operation, ?string $action, ?string $target): bool;
}
