<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Tests\Unit\Fixture;

use Override;
use Phil\FormsAutosaveBundle\Application\Contract\DraftOwner;

final class FixedOwner implements DraftOwner
{
    public function __construct(
        public ?string $user = 'ada',
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        return $this->user;
    }
}
