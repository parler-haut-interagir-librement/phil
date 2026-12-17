<?php

declare(strict_types=1);

namespace Phil\DocumentImport\Tests\Unit\Fixture;

/**
 * A stream wrapper over bytes held in memory that counts how many of them were read, to tell a bounded read from one
 * that takes the whole file.
 */
final class CountingStream
{
    public const string SCHEME = 'phil-counting';

    public static string $bytes = '';

    public static int $read = 0;

    /** @var resource|null set by PHP for each stream it opens */
    public $context;

    private int $at = 0;

    public static function register(string $bytes): void
    {
        self::$bytes = $bytes;
        self::$read = 0;

        if (!\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
    }

    public static function unregister(): void
    {
        stream_wrapper_unregister(self::SCHEME);
    }

    public function stream_open(): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr(self::$bytes, $this->at, $count);
        $this->at += \strlen($chunk);
        self::$read += \strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->at >= \strlen(self::$bytes);
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100644, 'size' => \strlen(self::$bytes)];
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function url_stat(): array
    {
        return $this->stream_stat();
    }
}
