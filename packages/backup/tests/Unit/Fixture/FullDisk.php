<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

/**
 * A disk with little room left: `full://<bytes>` takes that many bytes, then no more.
 */
final class FullDisk
{
    public const string SCHEME = 'full';

    /** @var resource|null */
    public $context;

    private int $room = 0;

    public static function with(int $room): string
    {
        if (!\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }

        return self::SCHEME.'://'.$room;
    }

    public function stream_open(string $path): bool
    {
        $this->room = (int) substr($path, \strlen(self::SCHEME) + 3);

        return true;
    }

    public function stream_write(string $data): int
    {
        $taken = min($this->room, \strlen($data));
        $this->room -= $taken;

        return $taken;
    }
}
