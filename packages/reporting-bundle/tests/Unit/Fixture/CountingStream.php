<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Unit\Fixture;

/**
 * A stream that keeps every write it is handed, one entry per write: how many writes a format makes, and how long.
 */
final class CountingStream
{
    public const string SCHEME = 'phil-counting-report';

    /** @var resource|null */
    public $context;

    /**
     * @var list<string>
     */
    public static array $writes = [];

    /**
     * An empty stream that keeps its writes whole: PHP hands them over in one piece, however long.
     *
     * @return resource
     */
    public static function open(): mixed
    {
        if (!\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }

        self::$writes = [];
        $stream = fopen(self::SCHEME.'://bytes', 'w');
        \assert(\is_resource($stream));
        stream_set_chunk_size($stream, 1 << 20);

        return $stream;
    }

    public function stream_open(): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        self::$writes[] = $data;

        return \strlen($data);
    }

    public function stream_flush(): bool
    {
        return true;
    }
}
