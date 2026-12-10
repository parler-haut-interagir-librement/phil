<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use Override;
use Phil\ConversationBundle\Application\Contract\MessageSealer;
use SensitiveParameter;

/**
 * A sealer that keeps the texts as they are, for tests that do not read the sealed format.
 */
final readonly class PlainSealer implements MessageSealer
{
    #[Override]
    public function seal(#[SensitiveParameter] string $text, string $context): string
    {
        return $text;
    }

    #[Override]
    public function open(string $sealed, string $context): string
    {
        return $sealed;
    }

    #[Override]
    public function currentKey(): string
    {
        return 'plain';
    }
}
