<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Contract;

use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;

/**
 * Where the rectifications asked without an account go: a mailbox, a ticket queue. The person who reads them has the
 * legal delay to answer — 30 days under Québec's Law 25, one month under the GDPR — and replies to the verified address.
 */
interface RectificationInbox
{
    public function receive(GuestRectification $rectification): void;
}
