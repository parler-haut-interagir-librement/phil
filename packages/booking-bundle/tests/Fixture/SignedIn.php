<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Override;
use Phil\BookingBundle\Application\Contract\CurrentHolder;

final class SignedIn implements CurrentHolder
{
    public ?string $holder = null;

    #[Override]
    public function current(): ?string
    {
        return $this->holder;
    }
}
