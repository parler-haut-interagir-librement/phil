<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string, array<array-key, mixed>}> */
    public array $entries = [];

    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->entries[] = [$level, (string) $message, $context];
    }
}
