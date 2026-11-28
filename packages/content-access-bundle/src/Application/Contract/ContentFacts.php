<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application\Contract;

use Phil\ContentAccess\Viewer;

/**
 * The application's own facts about a content and a viewer, for the rules of access to read beside the facts of the
 * library: a lesson completed, a profile field, an attendance. A service implementing it is tagged
 * `phil_content_access.facts` by autoconfiguration.
 *
 * A fact that costs a read is given as a closure without parameters: the rule calls it only when a condition asks for
 * it. An implementation keeps nothing from one request to the next.
 */
interface ContentFacts
{
    /**
     * Whether this provider knows facts about that content.
     */
    public function supports(ProtectedContent $content): bool;

    /**
     * The facts, by name: a value, or a closure without parameters that returns it. A name the library sets
     * (`viewer.*`, `now`) or another provider already gave is refused.
     *
     * @return array<string, mixed>
     */
    public function factsFor(ProtectedContent $content, Viewer $viewer): array;
}
