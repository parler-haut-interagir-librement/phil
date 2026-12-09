<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use RuntimeException;

/**
 * A store whose every write fails, as a cache or a database that went down.
 */
final class FailingStore implements ChallengeStore, ConfirmationStore
{
    #[Override]
    public function put(string $key, string $value): void
    {
        throw new RuntimeException('down');
    }

    #[Override]
    public function take(string $key): ?string
    {
        throw new RuntimeException('down');
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        throw new RuntimeException('down');
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        return null;
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        throw new RuntimeException('down');
    }
}
