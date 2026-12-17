<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use Override;
use Phil\ExternalEntitlements\Contract\EmailMembers;
use SensitiveParameter;

/**
 * The member id of an address without any account: `sha256:` and the SHA-256 of the address, trimmed and in lowercase.
 * The application computes the same id from the confirmed address of its user, and never from an unconfirmed one.
 */
final readonly class HashedEmailMembers implements EmailMembers
{
    #[Override]
    public function memberId(#[SensitiveParameter] string $email): string
    {
        return 'sha256:'.hash('sha256', strtolower(trim($email)));
    }
}
