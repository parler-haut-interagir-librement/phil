<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

/**
 * An archive another process changes while it is read, `changing://`: each opening gives the next content of
 * `$openings`, the last one again after that, and a stream wound back after a read gives `$rewound`, when it is set.
 * Its size stays the one of the content it was opened on.
 */
final class ChangingArchive
{
    public const string SCHEME = 'changing';

    /** @var list<string> */
    public static array $openings = [];

    public static ?string $rewound = null;

    /** @var resource|null */
    public $context;

    private string $content = '';

    private int $size = 0;

    private int $position = 0;

    private bool $wasRead = false;

    public static function of(string ...$openings): string
    {
        if (!\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }

        self::$openings = array_values($openings);
        self::$rewound = null;

        return self::SCHEME.'://archive';
    }

    public function stream_open(): bool
    {
        $this->content = self::$openings[0];
        $this->size = \strlen($this->content);
        if (1 < \count(self::$openings)) {
            array_shift(self::$openings);
        }

        return true;
    }

    public function stream_read(int $count): string
    {
        $this->wasRead = true;
        $read = substr($this->content, $this->position, $count);
        $this->position += \strlen($read);

        return $read;
    }

    public function stream_seek(int $offset): bool
    {
        if (0 === $offset && $this->wasRead) {
            $this->content = self::$rewound ?? $this->content;
        }

        $this->position = $offset;

        return true;
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->content);
    }

    /**
     * @return array{size: int}
     */
    public function stream_stat(): array
    {
        return ['size' => $this->size];
    }
}
