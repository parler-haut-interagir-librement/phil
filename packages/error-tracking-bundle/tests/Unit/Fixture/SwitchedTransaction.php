<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Unit\Fixture;

use Override;
use Phil\ErrorTrackingBundle\Application\Contract\OpenTransaction;

final class SwitchedTransaction implements OpenTransaction
{
    public bool $open = false;

    #[Override]
    public function isOpen(): bool
    {
        return $this->open;
    }
}
