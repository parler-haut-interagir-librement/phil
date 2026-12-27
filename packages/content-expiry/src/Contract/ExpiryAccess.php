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
     * Whether the person may name a reviewer, and set or remove an embargo and an expiry date.
     */
    public function mayPlan(string $actor, Publication $publication): bool;
}
