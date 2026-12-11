<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration\App;

/**
 * A message routed to the transport `async`, never handled: the tests read where it was written.
 */
final readonly class Ping
{
    public function __construct(public string $note)
    {
    }
}
