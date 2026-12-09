<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Phil\WebauthnStepUp\Contract\CredentialSource;
use Phil\WebauthnStepUp\StoredCredential;

/**
 * A credential source in memory that records the uses it is told of.
 */
final class Credentials implements CredentialSource
{
    /** @var list<array{string, string, int}> */
    public array $uses = [];

    /**
     * @param array<string, list<StoredCredential>> $credentials by user
     */
    public function __construct(
        public array $credentials = [],
    ) {
    }

    #[Override]
    public function credentialsOf(string $user): array
    {
        return $this->credentials[$user] ?? [];
    }

    #[Override]
    public function recordUse(string $user, string $credentialId, int $signCount): void
    {
        $this->uses[] = [$user, $credentialId, $signCount];
    }
}
