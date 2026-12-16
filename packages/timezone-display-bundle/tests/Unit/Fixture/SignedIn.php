<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Fixture;

use Override;
use Phil\TimezoneDisplayBundle\Application\Contract\CurrentAccountInterface;

/**
 * The account a test signs in, or none.
 */
final class SignedIn implements CurrentAccountInterface
{
    public function __construct(
        public ?string $account = null,
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->account;
    }
}
