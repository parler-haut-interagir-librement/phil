<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Infrastructure\InMemory\InMemoryExchanges;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryExchanges::class)]
final class InMemoryExchangesTest extends ExchangeRepositoryContract
{
    #[Override]
    protected function repository(): ExchangeRepository
    {
        return new InMemoryExchanges();
    }
}
