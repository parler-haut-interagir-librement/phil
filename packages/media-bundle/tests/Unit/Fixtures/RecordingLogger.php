<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The level and the message of each entry, in order.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{string, string}> */
    public array $logged = [];

    /** @var list<array<array-key, mixed>> the context of each entry */
    public array $contexts = [];

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logged[] = [\is_string($level) ? $level : '', (string) $message];
        $this->contexts[] = $context;
    }
}
