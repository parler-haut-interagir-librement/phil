<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Fixtures;

use Phil\SecretsRotation\Contract\RewrapProgressInterface;

/**
 * What remains to rewrap, as the test sets it, per version.
 */
final class ScriptedRewrap implements RewrapProgressInterface
{
    /** @var array<int, int> */
    public array $remaining = [];

    /** @var list<array{string, int}> */
    public array $asked = [];

    public function remaining(string $secret, int $version): int
    {
        $this->asked[] = [$secret, $version];

        return $this->remaining[$version] ?? 0;
    }
}
