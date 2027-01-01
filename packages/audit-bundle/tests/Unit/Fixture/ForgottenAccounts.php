<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture;

use Override;
use Phil\AuditBundle\Application\Contract\PersonalValueEraser;

final class ForgottenAccounts implements PersonalValueEraser
{
    /** @var list<string> */
    public array $forgotten = [];

    #[Override]
    public function forget(string $account): void
    {
        $this->forgotten[] = $account;
    }
}
