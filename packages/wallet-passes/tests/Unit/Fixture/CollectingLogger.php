<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps each line as text, its context included.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (\is_string($level) ? $level : '').' '.$message.' '.json_encode($context, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
