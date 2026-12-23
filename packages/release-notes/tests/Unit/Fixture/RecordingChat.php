<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit\Fixture;

use Override;
use Phil\Migration\Publisher;

/**
 * Keeps each message sent, with its transport.
 */
final class RecordingChat implements Publisher
{
    /** @var list<array{string, string}> */
    public array $sent = [];

    #[Override]
    public function publish(string $transport, string $message): void
    {
        $this->sent[] = [$transport, $message];
    }
}
