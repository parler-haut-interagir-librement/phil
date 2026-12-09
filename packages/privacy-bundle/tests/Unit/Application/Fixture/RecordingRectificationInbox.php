<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Fixture;

use Override;
use Phil\PrivacyBundle\Application\Contract\RectificationInbox;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;

final class RecordingRectificationInbox implements RectificationInbox
{
    /**
     * @var list<GuestRectification>
     */
    public array $received = [];

    #[Override]
    public function receive(GuestRectification $rectification): void
    {
        $this->received[] = $rectification;
    }
}
