<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration\Pool;

/**
 * Writes one row named by its label, in the tenant the message is handled in. It may begin a transaction and leave
 * it open, fail once it has written, or enter a tenant itself before writing, as a handler that serves every tenant
 * does.
 */
final readonly class RecordWrite
{
    public function __construct(
        public string $label,
        public bool $leaveOpen = false,
        public bool $fail = false,
        public ?string $enter = null,
    ) {
    }
}
