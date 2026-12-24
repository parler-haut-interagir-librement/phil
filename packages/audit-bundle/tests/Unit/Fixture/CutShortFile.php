<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture;

/**
 * A file one byte longer than what its disk gives back, as a stream wrapper.
 */
final class CutShortFile
{
    public static string $content = '';

    /** @var resource|null */
    public $context;

    private int $position = 0;

    public function stream_open(): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        $bytes = substr(self::$content, $this->position, $count);
        $this->position += \strlen($bytes);

        return $bytes;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen(self::$content);
    }

    public function stream_lock(): bool
    {
        return true;
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100600, 'size' => \strlen(self::$content) + 1];
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function url_stat(): array
    {
        return $this->stream_stat();
    }
}
