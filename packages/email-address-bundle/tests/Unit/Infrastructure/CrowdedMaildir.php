<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Tests\Unit\Infrastructure;

/**
 * A stream wrapper that lists a Maildir of 20 000 messages, the most recent first, without writing them: each message
 * holds its own name.
 *
 * The method names are PHP's own.
 */
final class CrowdedMaildir
{
    public const string SCHEME = 'phil-crowded-maildir';

    public const int MESSAGES = 20_000;

    /** @var resource|null set by PHP */
    public $context;

    private int $next = self::MESSAGES;

    private string $unread = '';

    public static function name(int $number): string
    {
        return \sprintf('17%08d.message.host', $number);
    }

    public function dir_opendir(): bool
    {
        return true;
    }

    public function dir_readdir(): string|false
    {
        return $this->next > 0 ? self::name($this->next--) : false;
    }

    public function dir_closedir(): bool
    {
        return true;
    }

    public function dir_rewinddir(): bool
    {
        $this->next = self::MESSAGES;

        return true;
    }

    public function stream_open(string $path): bool
    {
        $this->unread = basename($path);

        return true;
    }

    public function stream_read(int $count): string
    {
        $read = substr($this->unread, 0, $count);
        $this->unread = substr($this->unread, $count);

        return $read;
    }

    public function stream_eof(): bool
    {
        return '' === $this->unread;
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100644];
    }

    /**
     * Owned by the process, whose groups PHP would otherwise look up for each file.
     *
     * @return array<string, int>
     */
    public function url_stat(string $path): array
    {
        return ['uid' => (int) getmyuid(), 'mode' => str_ends_with($path, '/new') ? 0o040755 : 0o100644];
    }
}
