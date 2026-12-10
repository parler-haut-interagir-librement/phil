<?php

declare(strict_types=1);

namespace Phil\LiveChat\Contract;

use Phil\LiveChat\Transcript;
use SensitiveParameter;

/**
 * Sends the transcript of a chat to the address the visitor gave for it. The address is used for this message only:
 * neither the library nor the mailer keeps it.
 */
interface TranscriptMailerInterface
{
    public function send(#[SensitiveParameter] string $address, Transcript $transcript): void;
}
