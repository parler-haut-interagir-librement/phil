<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Exception\ActionRefused;

/**
 * What happens to a content at its expiry date. The strongest one an application offers should be its trash: an action
 * never deletes for good.
 */
interface ExpiryAction
{
    /**
     * 1 to 64 lower-case letters, digits or `_`; its label is `action.<name>` in the `phil_content_expiry` domain.
     */
    public function name(): string;

    /**
     * Whether readers no longer see the content once it has expired.
     */
    public function hides(): bool;

    /**
     * Applies the action. A failed run is tried again: applied twice, the action does no more than once.
     *
     * @param string|null $target what the action needs, such as a section
     *
     * @throws ActionRefused when the content does not allow it now
     */
    public function apply(Publication $publication, ?string $target): void;
}
