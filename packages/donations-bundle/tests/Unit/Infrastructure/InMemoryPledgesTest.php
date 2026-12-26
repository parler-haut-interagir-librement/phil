<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryPledges::class)]
final class InMemoryPledgesTest extends PledgeRepositoryContract
{
    #[Override]
    protected function repository(): PledgeRepository
    {
        return new InMemoryPledges();
    }
}
