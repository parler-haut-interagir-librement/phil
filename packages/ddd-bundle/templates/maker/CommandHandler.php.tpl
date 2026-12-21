<?php

declare(strict_types=1);

namespace {{namespace}};

use {{messageClass}};
use Phil\DddBundle\Application\Attribute\AsCommandHandler;

/**
 * Handles {{message}}, in the transaction of the command bus.
 */
#[AsCommandHandler]
final readonly class {{class}}
{
    public function __invoke({{message}} $command): void
    {
    }
}
