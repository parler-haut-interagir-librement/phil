<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Filesystem;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\PrivacyBundle\Application\Contract\StreamingExportArchive;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Identifier;
use Phil\PrivacyBundle\Domain\Secret\KeyDerivation;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Exports as encrypted files of a private directory: `<reference>.<expiry>.export`, `0600` in a `0700` directory, sealed
 * with libsodium under a key derived from the application secret: whole by `put()`, chunk by chunk by `write()`, and read
 * back from either.
 *
 * The expiry is in the name so that a purge needs no index and no decryption. An export whose expiry has come reads
 * as absent before it is opened, whether or not the purge has removed it yet; a file that cannot be opened reads as
 * absent too: it is not an export anyone can use.
 */
final readonly class EncryptedExportArchive implements StreamingExportArchive
{
    private const string TEMPORARY = '.phil-export-';

    private string $key;

    public function __construct(
        private string $directory,
        #[SensitiveParameter]
        string $secret,
        private ClockInterface $clock = new NativeClock(),
    ) {
        $this->key = KeyDerivation::key($secret, KeyDerivation::EXPORT_ARCHIVE);
    }

    #[Override]
    public function put(string $reference, string $content, DateTimeImmutable $expiresAt): void
    {
        $this->guard($reference);
        new Filesystem()->mkdir($this->directory, 0o700);

        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = $nonce.sodium_crypto_secretbox($content, $nonce, $this->key);
        $this->publish($reference, $expiresAt, static fn (string $temporary): bool => \strlen($sealed) === @file_put_contents($temporary, $sealed));
    }

    #[Override]
    public function write(string $reference, iterable $pieces, DateTimeImmutable $expiresAt): void
    {
        $this->guard($reference);
        new Filesystem()->mkdir($this->directory, 0o700);

        $this->publish($reference, $expiresAt, function (string $temporary) use ($reference, $pieces): bool {
            $out = @fopen($temporary, 'w');

            if (false === $out) {
                return false;
            }

            try {
                $written = new SealedStream($this->key, $reference)->seal($out, $pieces);
            } finally {
                $closed = fclose($out);
            }

            return $written && $closed;
        });
    }

    #[Override]
    public function get(string $reference): ?string
    {
        $pieces = $this->read($reference);

        return null === $pieces ? null : implode('', [...$pieces]);
    }

    #[Override]
    public function read(string $reference): ?iterable
    {
        $this->guard($reference);

        $now = $this->clock->now()->getTimestamp();

        foreach ($this->files($reference.'.*.export') as $path) {
            if ($this->expiry($path) > $now) {
                return $this->open($path, $reference);
            }
        }

        return null;
    }

    #[Override]
    public function purgeExpired(DateTimeImmutable $now): int
    {
        $purged = 0;

        foreach ($this->files('*.export') as $path) {
            if ($this->expiry($path) <= $now->getTimestamp()) {
                new Filesystem()->remove($path);
                ++$purged;
            }
        }

        // What a process killed while it wrote left behind; a day is longer than any export takes.
        foreach ($this->files(self::TEMPORARY.'*') as $path) {
            if ((int) filemtime($path) <= $now->getTimestamp() - 86400) {
                new Filesystem()->remove($path);
            }
        }

        return $purged;
    }

    /**
     * Gives the writer a temporary file, then its path to what it wrote whole.
     *
     * @param Closure(string): bool $writer whether everything was written
     */
    private function publish(string $reference, DateTimeImmutable $expiresAt, Closure $writer): void
    {
        $temporary = $this->temporary();

        try {
            if (!$writer($temporary) || !@rename($temporary, \sprintf('%s/%s.%d.export', $this->directory, $reference, $expiresAt->getTimestamp()))) {
                throw $this->unwritable();
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * The pieces of a file, null when it cannot be opened whole: a sealed stream is authenticated to its end, then read
     * again through the same handle, which a file renamed over it meanwhile does not change.
     *
     * @return iterable<string>|null
     */
    private function open(string $path, string $reference): ?iterable
    {
        $in = @fopen($path, 'r');

        if (false === $in) {
            return null;
        }

        if (SealedStream::MAGIC !== stream_get_contents($in, \strlen(SealedStream::MAGIC))) {
            return $this->box((string) stream_get_contents($in, -1, 0));
        }

        $stream = new SealedStream($this->key, $reference);

        try {
            foreach ($stream->open($in) as $chunk) {
                sodium_memzero($chunk);
            }
        } catch (InvalidPrivacyValue) {
            return null;
        }

        return $stream->open($in);
    }

    /**
     * What `put()` seals, whole.
     *
     * @return list<string>|null
     */
    private function box(#[SensitiveParameter] string $sealed): ?array
    {
        if (\strlen($sealed) < \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }

        $content = sodium_crypto_secretbox_open(substr($sealed, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($sealed, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return false === $content ? null : [$content];
    }

    /**
     * The files of the directory; none when it cannot be read, so that an export nobody can read is one that is absent.
     *
     * @return list<string>
     */
    private function files(string $pattern): array
    {
        $files = glob($this->directory.'/'.$pattern);

        return \is_array($files) ? $files : [];
    }

    /**
     * The expiry in the file's name, as a Unix timestamp; 0, long past, when the name holds none.
     */
    private function expiry(string $path): int
    {
        return (int) explode('.', basename($path))[1];
    }

    /**
     * An empty file of the directory, `0600` from its creation; its name does not end in `.export`, so that no read
     * or purge takes it for an export.
     */
    private function temporary(): string
    {
        // tempnam() falls back to the system's directory when it cannot write in this one.
        $directory = (string) realpath($this->directory);
        $file = @tempnam($directory, self::TEMPORARY);

        if (false === $file || \dirname($file) !== $directory) {
            if (\is_string($file)) {
                unlink($file);
            }

            throw $this->unwritable();
        }

        return $file;
    }

    private function unwritable(): IOException
    {
        return new IOException(\sprintf('The export cannot be written in the directory "%s".', $this->directory), 0, null, $this->directory);
    }

    private function guard(string $reference): void
    {
        if (1 !== preg_match(Identifier::PATTERN, $reference)) {
            throw InvalidPrivacyValue::because('An export reference is a lowercase UUID or 32 lowercase hexadecimal characters.');
        }
    }
}
