<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use Override;
use Phil\LiveChat\Contract\TranscriptMailerInterface;
use Phil\LiveChat\Transcript;
use SensitiveParameter;

/**
 * Keeps every transcript sent, with its address.
 */
final class RecordingMailer implements TranscriptMailerInterface
{
    /** @var list<array{string, Transcript}> */
    public array $sent = [];

    #[Override]
    public function send(#[SensitiveParameter] string $address, Transcript $transcript): void
    {
        $this->sent[] = [$address, $transcript];
    }
}
