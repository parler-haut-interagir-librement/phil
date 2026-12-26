<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Functional\App;

use Override;
use Phil\NotificationsBundle\Application\Contract\CurrentRecipient;

/**
 * Nobody reads their notifications in the application of the tests; phil/notifications-bundle asks who would.
 */
final readonly class Nobody implements CurrentRecipient
{
    #[Override]
    public function id(): ?string
    {
        return null;
    }
}
