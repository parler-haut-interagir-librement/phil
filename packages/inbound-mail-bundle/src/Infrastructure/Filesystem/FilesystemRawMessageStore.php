<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Filesystem;

use DateTimeImmutable;
use FilesystemIterator;
use JsonException;
use Override;
use Phil\InboundMailBundle\Application\Contract\RawMessageSealerInterface;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Phil\InboundMailBundle\Domain\RawMessage;
use RuntimeException;
use SplFileInfo;

/**
 * Keeps raw messages in files of a directory, sealed when a sealer is given: one file per key, under a subdirectory
 * of its first two characters, its modification time the moment the message was received.
 *
 * That a message was processed is an empty file beside it, `<key>.processed`.
 *
 * A file is written beside its place and linked into it, which fails when a file of the key is already there: two
 * workers that receive the same message keep it once, and a file is never read half written. A file that cannot be
 * opened — sealed under a key the KMS no longer holds, or altered — reads as no message.
 */
final readonly class FilesystemRawMessageStore implements RawMessageStoreInterface
{
    private const string KEY = '/^[0-9a-f]{64}$/D';

    private const string PROCESSED = '.processed';

    public function __construct(
        private string $directory,
        private ?RawMessageSealerInterface $sealer = null,
    ) {
    }

    /**
     * @throws RuntimeException when the directory cannot be written
     */
    #[Override]
    public function add(RawMessage $message): bool
    {
        $path = $this->path($message->key);

        if (is_file($path)) {
            return false;
        }

        $directory = \dirname($path);

        @mkdir($directory, 0o700, true);

        if (!is_dir($directory)) {
            throw new RuntimeException(\sprintf('The directory "%s" cannot be created.', $directory));
        }

        $content = json_encode(['recipients' => $message->recipients, 'received_at' => $message->receivedAt->format('U.u')], \JSON_THROW_ON_ERROR)."\n".$message->raw;
        $temporary = $directory.'/.'.$message->key.'.'.sodium_bin2hex(random_bytes(8));

        if (false === @file_put_contents($temporary, $this->sealer?->seal($content, $message->key) ?? $content)) {
            throw new RuntimeException(\sprintf('The directory "%s" cannot be written.', $directory));
        }

        @chmod($temporary, 0o600);
        touch($temporary, $message->receivedAt->getTimestamp());

        try {
            if (@link($temporary, $path)) {
                return true;
            }

            if (is_file($path)) {
                return false;
            }

            throw new RuntimeException(\sprintf('The directory "%s" takes no hard link.', $directory));
        } finally {
            @unlink($temporary);
        }
    }

    #[Override]
    public function get(string $key): ?RawMessage
    {
        if (1 !== preg_match(self::KEY, $key)) {
            return null;
        }

        $content = @file_get_contents($this->path($key));

        if (false === $content) {
            return null;
        }

        $content = $this->sealer instanceof RawMessageSealerInterface ? $this->sealer->open($content, $key) : $content;
        [$header, $raw] = explode("\n", $content ?? '', 2) + ['', ''];

        try {
            $values = json_decode($header, true, 3, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!\is_array($values) || !\is_array($values['recipients'] ?? null) || !array_is_list($values['recipients']) || !\is_string($values['received_at'] ?? null)) {
            return null;
        }

        $receivedAt = DateTimeImmutable::createFromFormat('U.u', $values['received_at']);
        $recipients = [];

        foreach ($values['recipients'] as $recipient) {
            if (!\is_string($recipient)) {
                return null;
            }

            $recipients[] = $recipient;
        }

        if (false === $receivedAt) {
            return null;
        }

        try {
            return new RawMessage($key, $raw, $recipients, $receivedAt);
        } catch (InvalidStoredMessage) {
            return null;
        }
    }

    #[Override]
    public function markProcessed(string $key): void
    {
        if (1 === preg_match(self::KEY, $key) && is_file($this->path($key))) {
            touch($this->path($key).self::PROCESSED);
        }
    }

    #[Override]
    public function isProcessed(string $key): bool
    {
        return 1 === preg_match(self::KEY, $key) && is_file($this->path($key).self::PROCESSED);
    }

    #[Override]
    public function unprocessed(DateTimeImmutable $before, int $limit): array
    {
        $waiting = [];

        foreach ($this->files() as $file) {
            $key = $file->getFilename();

            if (1 === preg_match(self::KEY, $key) && $file->getMTime() < $before->getTimestamp() && !is_file($file->getPathname().self::PROCESSED)) {
                $waiting[$key] = $file->getMTime();
            }
        }

        asort($waiting);

        return \array_slice(array_keys($waiting), 0, $limit);
    }

    #[Override]
    public function incinerate(DateTimeImmutable $before): int
    {
        $removed = 0;

        foreach ($this->files() as $file) {
            $message = 1 === preg_match(self::KEY, $file->getFilename());

            // A note goes with its message; a temporary file is one a stopped worker left behind.
            if ((!$message && !str_starts_with($file->getFilename(), '.')) || $file->getMTime() >= $before->getTimestamp()) {
                continue;
            }

            if ($message) {
                if (@unlink($file->getPathname())) {
                    ++$removed;
                }

                @unlink($file->getPathname().self::PROCESSED);
            } else {
                @unlink($file->getPathname());
            }
        }

        return $removed;
    }

    /**
     * The files of every subdirectory.
     *
     * @return iterable<SplFileInfo>
     */
    private function files(): iterable
    {
        if (!is_dir($this->directory)) {
            return;
        }

        foreach (new FilesystemIterator($this->directory, FilesystemIterator::SKIP_DOTS) as $shard) {
            if (!$shard instanceof SplFileInfo || !$shard->isDir()) {
                continue;
            }

            foreach (new FilesystemIterator($shard->getPathname(), FilesystemIterator::SKIP_DOTS) as $file) {
                if ($file instanceof SplFileInfo) {
                    yield $file;
                }
            }
        }
    }

    private function path(string $key): string
    {
        return $this->directory.'/'.substr($key, 0, 2).'/'.$key;
    }
}
