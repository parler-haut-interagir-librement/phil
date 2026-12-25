<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Application\Fixture;

use Phil\TenancyBundle\Application\Contract\GuardedActivation;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use RuntimeException;

/**
 * Refuses the tenants it lists, which a test may change on the way; `calls` keeps what it was asked, in order.
 */
final class GuardingActivation implements GuardedActivation
{
    /** @var list<string> */
    public array $calls = [];

    /**
     * @param list<string> $refused
     */
    public function __construct(
        public array $refused = [],
    ) {
    }

    public function assertCanActivate(TenantId $tenant): void
    {
        $this->calls[] = '?'.$tenant->value;

        if (\in_array($tenant->value, $this->refused, true)) {
            throw new RuntimeException('refuses '.$tenant->value);
        }
    }

    public function activate(TenantId $tenant): void
    {
        $this->calls[] = $tenant->value;
    }

    public function deactivate(): void
    {
        $this->calls[] = '-';
    }
}
