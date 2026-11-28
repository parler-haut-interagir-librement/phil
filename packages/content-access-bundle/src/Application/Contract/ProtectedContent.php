<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application\Contract;

use Phil\ContentAccess\AccessPolicy;

/**
 * A content of the application that carries an access policy: an article, an episode, a lesson, an event. The voter, the
 * Twig functions and `ContentAccess` take it in place of the policy, and hand it to the providers of facts, so that a
 * rule may read what the application knows of that content and that viewer.
 */
interface ProtectedContent
{
    public function accessPolicy(): AccessPolicy;
}
