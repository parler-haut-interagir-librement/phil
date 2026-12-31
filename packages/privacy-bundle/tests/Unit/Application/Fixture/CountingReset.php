<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Fixture;

use Override;
use Symfony\Contracts\Service\ResetInterface;

final class CountingReset implements ResetInterface
{
    public int $calls = 0;

    #[Override]
    public function reset(): void
    {
        ++$this->calls;
    }
}
