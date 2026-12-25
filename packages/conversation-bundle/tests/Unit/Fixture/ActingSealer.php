<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ConversationBundle\Application\Contract\MessageSealer;
use SensitiveParameter;

/**
 * A sealer that lets another request run to its end while it seals, as a remote key management service leaves the time.
 */
final class ActingSealer implements MessageSealer
{
    public ?Closure $other = null;

    private readonly SealerStandIn $inner;

    public function __construct()
    {
        $this->inner = new SealerStandIn();
    }

    #[Override]
    public function seal(#[SensitiveParameter] string $text, string $context): string
    {
        $other = $this->other;
        $this->other = null;

        if ($other instanceof Closure) {
            $other();
        }

        return $this->inner->seal($text, $context);
    }

    #[Override]
    public function open(string $sealed, string $context): string
    {
        return $this->inner->open($sealed, $context);
    }

    #[Override]
    public function currentKey(): string
    {
        return $this->inner->currentKey();
    }
}
