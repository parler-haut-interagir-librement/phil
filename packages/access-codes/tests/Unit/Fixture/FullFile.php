<?php

declare(strict_types=1);

namespace Phil\AccessCodes\Tests\Unit\Fixture;

use Override;
use SplTempFileObject;

/**
 * A file on a disk with room for some bytes only, or one whose last bytes never reach the disk.
 */
final class FullFile extends SplTempFileObject
{
    public function __construct(private int $room, private readonly bool $flushes = true)
    {
        parent::__construct();
    }

    #[Override]
    public function fwrite(string $data, ?int $length = null): int|false
    {
        $written = min(\strlen($data), $this->room);
        $this->room -= $written;

        return 0 === $written ? false : $written;
    }

    #[Override]
    public function fflush(): bool
    {
        return $this->flushes;
    }
}
