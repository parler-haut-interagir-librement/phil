<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

/**
 * A stream wrapper that only records what it is asked: a stat or an opening, as a fetch over the network would be.
 */
final class SpyStream
{
    /** @var list<string> */
    public static array $asked = [];

    /** @var resource|null */
    public $context;

    /**
     * @return false
     */
    public function url_stat(string $path): bool
    {
        self::$asked[] = 'stat '.$path;

        return false;
    }

    public function stream_open(string $path): bool
    {
        self::$asked[] = 'open '.$path;

        return false;
    }
}
