<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Fixtures;

use Phil\SecretsRotation\Contract\VerificationObserverInterface;

/**
 * Keeps the previous keys a signature was accepted under.
 */
final class RecordingObserver implements VerificationObserverInterface
{
    /** @var list<array{string, int}> */
    public array $seen = [];

    public function verifiedUnderPrevious(string $secret, int $version): void
    {
        $this->seen[] = [$secret, $version];
    }
}
