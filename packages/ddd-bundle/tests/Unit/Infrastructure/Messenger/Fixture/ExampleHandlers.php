<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;

/**
 * A handler of the command bus with no Messenger attribute, on the class and on a method.
 */
#[AsCommandHandler]
final readonly class ExampleHandlers
{
    public function __invoke(ExampleCommand $command): void
    {
    }

    #[AsCommandHandler]
    public function handle(ExampleCommand $command): void
    {
    }
}
