<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Functional\App;

use Override;
use Phil\PrivacyBundle\Application\Contract\GuestLinkSender;
use Phil\PrivacyBundle\Application\Contract\RectificationInbox;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequest;

/**
 * The links of the requests without an account and their rectifications, kept instead of sent.
 */
final class RecordingGuestLinks implements GuestLinkSender, RectificationInbox
{
    /**
     * @var list<GuestRectification>
     */
    public array $rectifications = [];

    /**
     * @var list<array{GuestRequest, string}>
     */
    public array $sent = [];

    #[Override]
    public function send(GuestRequest $request, string $token): void
    {
        $this->sent[] = [$request, $token];
    }

    #[Override]
    public function receive(GuestRectification $rectification): void
    {
        $this->rectifications[] = $rectification;
    }
}
