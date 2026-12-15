<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Override;
use Phil\MediaBundle\Application\Contract\NamedMediaStorage;

/**
 * A storage that notes what it is given: each original with the name it was sent under, and each other key.
 */
final class NamedStorage implements NamedMediaStorage
{
    /** @var list<array{string, string, string}> */
    public array $originals = [];

    /** @var list<string> */
    public array $written = [];

    #[Override]
    public function writeOriginal(string $key, string $contents, string $filename): void
    {
        $this->originals[] = [$key, $contents, $filename];
    }

    #[Override]
    public function write(string $key, string $contents): void
    {
        $this->written[] = $key;
    }

    #[Override]
    public function read(string $key): ?string
    {
        return null;
    }

    #[Override]
    public function deletePrefix(string $prefix): void
    {
    }
}
