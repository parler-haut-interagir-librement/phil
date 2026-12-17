<?php

declare(strict_types=1);

namespace Phil\Ddd\Bus;

use Phil\Ddd\Exception\DomainError;

interface CommandBus
{
    /**
     * @throws DomainError if an invariant refuses the command
     */
    public function dispatch(Command $command): void;
}
