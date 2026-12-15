<?php

declare(strict_types=1);

namespace Phil\UploadScanBundle\Tests\Unit\Fixture;

/**
 * A buffer that keeps a few bytes and refuses the rest, as a temporary file on a full disk; it can also refuse to
 * open. The scheme `phil-short-buffer://<bytes kept>` keeps that many; `phil-short-buffer://closed` does not open.
 */
final class ShortBuffer
{
    public const string SCHEME = 'phil-short-buffer';

    /** @var resource|null */
    public $context;

    private int $room = 0;

    private string $bytes = '';

    private int $position = 0;

    public static function keeping(int $bytes): string
    {
        self::register();

        return self::SCHEME.'://'.$bytes;
    }

    public static function closed(): string
    {
        self::register();

        return self::SCHEME.'://closed';
    }

    public function stream_open(string $path): bool
    {
        $room = substr($path, \strlen(self::SCHEME.'://'));

        if (!ctype_digit($room)) {
            return false;
        }

        $this->room = (int) $room;

        return true;
    }

    public function stream_write(string $data): int
    {
        $kept = substr($data, 0, max(0, $this->room - \strlen($this->bytes)));
        $this->bytes .= $kept;

        return \strlen($kept);
    }

    public function stream_read(int $count): string
    {
        $read = substr($this->bytes, $this->position, $count);
        $this->position += \strlen($read);

        return $read;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->bytes);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        $this->position = $offset;

        return \SEEK_SET === $whence;
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['size' => \strlen($this->bytes)];
    }

    private static function register(): void
    {
        if (!\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
    }
}
