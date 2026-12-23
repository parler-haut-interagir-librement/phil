<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Application;

use Phil\UserSecretsBundle\Domain\ValueObject\Owner;
use Phil\UserSecretsBundle\Domain\ValueObject\SecretName;

/**
 * What a verification found: how many secrets opened, and those that did not, by owner and name, with the key their
 * row names.
 */
final readonly class VerificationReport
{
    /**
     * @param list<array{owner: Owner, name: SecretName, keyId: string}> $unreadable
     */
    public function __construct(
        public int $readable,
        public array $unreadable,
    ) {
    }
}
