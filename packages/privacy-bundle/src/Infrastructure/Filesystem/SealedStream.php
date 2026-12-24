<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Filesystem;

use Generator;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use SensitiveParameter;

/**
 * A file sealed chunk by chunk with libsodium's secret stream (XChaCha20-Poly1305): the magic `PHILEXP` and a byte of
 * version, the header of the stream, then the ciphertext of each chunk, all of the same length but the last.
 *
 * Every chunk is authenticated with the magic, the version and the context the file was sealed for, and the last one
 * carries the final tag: a file altered, cut short, extended, its chunks moved, or given for another context, is refused.
 *
 * @internal
 */
final readonly class SealedStream
{
    public const string MAGIC = "PHILEXP\x01";

    public const int CHUNK = 65536;

    public function __construct(
        #[SensitiveParameter]
        private string $key,
        private string $context,
    ) {
    }

    /**
     * @param resource         $out
     * @param iterable<string> $pieces of any length
     *
     * @return bool whether every byte was written
     */
    public function seal(mixed $out, iterable $pieces): bool
    {
        $pushed = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key);
        $state = \is_string($pushed[0] ?? null) ? $pushed[0] : '';
        $header = \is_string($pushed[1] ?? null) ? $pushed[1] : '';

        if (!$this->put($out, self::MAGIC.$header)) {
            return false;
        }

        $buffer = '';

        foreach ($pieces as $piece) {
            $buffer .= $piece;
            $at = 0;

            // The chunk that may be the last waits for the piece after it.
            while (\strlen($buffer) - $at > self::CHUNK) {
                if (!$this->push($out, $state, substr($buffer, $at, self::CHUNK), \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE)) {
                    return false;
                }

                $at += self::CHUNK;
            }

            $buffer = substr($buffer, $at);
        }

        return $this->push($out, $state, $buffer, \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
    }

    /**
     * The chunks in clear, read from the start of the file.
     *
     * @param resource $in
     *
     * @return Generator<int, string>
     *
     * @throws InvalidPrivacyValue at the first chunk that does not authenticate, or when the file goes on past the last
     */
    public function open(mixed $in): Generator
    {
        rewind($in);
        $header = substr($this->take($in, \strlen(self::MAGIC) + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), \strlen(self::MAGIC));

        if (\SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES !== \strlen($header)) {
            throw $this->damaged();
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key);

        do {
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $this->take($in, self::CHUNK + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES), self::MAGIC.$this->context);

            if (false === $opened) {
                throw $this->damaged();
            }

            yield \is_string($opened[0] ?? null) ? $opened[0] : '';
        } while (\SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL !== ($opened[1] ?? null));

        if (false !== fgetc($in)) {
            throw $this->damaged();
        }
    }

    /**
     * @param resource $out
     */
    private function push(mixed $out, string &$state, string $chunk, int $tag): bool
    {
        return $this->put($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, self::MAGIC.$this->context, $tag));
    }

    /**
     * @param resource $out
     */
    private function put(mixed $out, string $bytes): bool
    {
        return \strlen($bytes) === @fwrite($out, $bytes);
    }

    /**
     * @param resource $in
     *
     * @return string fewer bytes than asked only at the end of the file
     */
    private function take(mixed $in, int $length): string
    {
        return (string) stream_get_contents($in, $length);
    }

    private function damaged(): InvalidPrivacyValue
    {
        return InvalidPrivacyValue::because('The export cannot be opened: it was altered, cut short or sealed under another secret.');
    }
}
