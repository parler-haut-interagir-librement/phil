<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Memory;

use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;

/**
 * The codes sent, in memory, for tests and demonstrations: forgotten at the end of the process, or by `reset()`.
 */
final class InMemoryCouponDeliveries implements CouponDeliveries
{
    /** @var array<string, string> the codes, each by itself */
    private array $sent = [];

    #[Override]
    public function wasSent(Code $code): bool
    {
        return isset($this->sent[$code->value]);
    }

    #[Override]
    public function recordSent(Code $code): void
    {
        $this->sent[$code->value] = $code->value;
    }

    public function reset(): void
    {
        $this->sent = [];
    }
}
