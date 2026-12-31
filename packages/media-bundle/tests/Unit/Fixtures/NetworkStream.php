<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use RuntimeException;

/**
 * A stream wrapper read as an object of S3 is: its size is not known, it does not move, it may fail on the way, and it
 * records when it is closed.
 */
final class NetworkStream
{
    public static string $contents = '';

    /** The byte its reading fails at. */
    public static ?int $failsAt = null;

    public static int $closed = 0;

    /** @var resource|null */
    public $context;

    private int $position = 0;

    /**
     * @return resource
     */
    public static function open(string $contents, ?int $failsAt = null): mixed
    {
        if (!\in_array('phil-media-network', stream_get_wrappers(), true)) {
            stream_wrapper_register('phil-media-network', self::class);
        }

        self::$contents = $contents;
        self::$failsAt = $failsAt;
        self::$closed = 0;
        $stream = fopen('phil-media-network://object', 'r');
        \assert(false !== $stream);

        return $stream;
    }

    public function stream_open(): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        if (null !== self::$failsAt && $this->position >= self::$failsAt) {
            throw new RuntimeException('The connection was cut.');
        }

        $read = substr(self::$contents, $this->position, min($count, 100));
        $this->position += \strlen($read);

        return $read;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen(self::$contents);
    }

    public function stream_stat(): false
    {
        return false;
    }

    public function stream_close(): void
    {
        ++self::$closed;
    }
}
