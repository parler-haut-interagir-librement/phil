<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final readonly class MethodWithAsMessageHandler
{
    #[AsCommandHandler]
    public function __invoke(ExampleCommand $command): void
    {
    }

    #[AsMessageHandler]
    public function other(ExampleCommand $command): void
    {
    }
}
