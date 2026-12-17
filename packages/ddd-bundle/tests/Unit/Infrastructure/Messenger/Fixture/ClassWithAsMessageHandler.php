<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture;

use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsQueryHandler]
#[AsMessageHandler]
final readonly class ClassWithAsMessageHandler
{
    public function __invoke(ExampleQuery $query): void
    {
    }
}
