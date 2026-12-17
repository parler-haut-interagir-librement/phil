<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Kofi;

use Override;
use Phil\ExternalEntitlements\Contract\EmailMembers;
use Phil\ExternalEntitlements\HashedEmailMembers;

/**
 * An application's accounts by their confirmed address, the others left to the hash of their address.
 */
final readonly class AccountsByEmail implements EmailMembers
{
    /**
     * @param array<string, string> $accounts the id of each account, by its confirmed address
     */
    public function __construct(private array $accounts)
    {
    }

    #[Override]
    public function memberId(string $email): string
    {
        return $this->accounts[strtolower(trim($email))] ?? new HashedEmailMembers()->memberId($email);
    }
}
