<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\TenancyDatabaseBundle\Domain\ValueObject\DatabaseCredentials;
use Phil\TenancyDatabaseBundle\Infrastructure\Credentials\CredentialSeal;

/**
 * The credentials of a dedicated database are opened each time its connection opens.
 */
#[Groups('tenancy')]
final readonly class CredentialSealBench
{
    private CredentialSeal $seal;

    private string $sealed;

    public function __construct()
    {
        $this->seal = new CredentialSeal(str_repeat('k', \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));
        $this->sealed = $this->seal->seal('wholesale', new DatabaseCredentials('wholesale', 'a password', 'db.example.com', 5432));
    }

    public function benchOpen(): void
    {
        $this->seal->open('wholesale', $this->sealed);
    }
}
