<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Override;
use Phil\PodcastBundle\Application\Contract\RemoteFiles;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SafeResponse;
use Phil\Url\Url;
use RuntimeException;

/**
 * Reads the files of another host through `phil/safe-http`: public addresses only, each redirect checked. An audio file
 * comes by parts, so that it is never whole in memory; a host that sends no part gives it only when it fits in one.
 */
final readonly class SafeRemoteFiles implements RemoteFiles
{
    public const int PART = 8_388_608;

    /**
     * @param SafeHttpClient $client its limits let `PART` bytes through
     */
    public function __construct(
        private SafeHttpClient $client,
    ) {
    }

    public static function limits(): Limits
    {
        return new Limits(timeout: 15.0, maxDuration: 120.0, maxBytes: self::PART, maxRedirects: 5, userAgent: 'PhilPodcastBundle/0.1');
    }

    #[Override]
    public function read(string $address, int $maxBytes): string
    {
        $response = $this->get($address, new ReadRule());

        return $response->complete && \strlen($response->body) <= $maxBytes ? $response->body : throw InputRefused::because(Refusal::Remote);
    }

    #[Override]
    public function size(string $address): ?int
    {
        $response = $this->peek($address);
        // Compressed on its way, it would be the size of something else.
        $size = null === $response->header('content-encoding') ? filter_var($response->header('content-length'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return false === $size ? null : $size;
    }

    #[Override]
    public function download(string $address, string $path, int $maxBytes): void
    {
        // The parts are asked where the redirects end: a header given here does not follow one to another host.
        $url = $this->peek($address)->url;
        $file = @fopen($path, 'w');

        if (false === $file) {
            throw new RuntimeException('The audio file cannot be written.');
        }

        try {
            $offset = 0;
            $total = null;
            $version = null;

            do {
                $part = $this->part($url, $offset);

                if (200 === $part->status && 0 === $offset && $part->complete && \strlen($part->body) <= $maxBytes) {
                    $this->write($file, $part->body);

                    return;
                }

                $size = $this->sizeOf($part, $offset);

                if ($size > $maxBytes) {
                    throw InputRefused::because(Refusal::AudioSize, ['%max%' => intdiv($maxBytes, 1_048_576)]);
                }

                $total ??= $size;
                $version ??= $part->header('etag');

                // Replaced there between two parts, it would come out made of both.
                if ($size !== $total || $version !== $part->header('etag')) {
                    throw InputRefused::because(Refusal::Remote);
                }

                $this->write($file, $part->body);
                $offset += \strlen($part->body);
            } while ($offset < $total);
        } finally {
            fclose($file);
        }
    }

    /**
     * The headers of a file, after its redirects; its body is not read.
     */
    private function peek(string $address): SafeResponse
    {
        return $this->get($address, new ReadRule('audio/*, */*;q=0.5', ['application/x-none']));
    }

    private function get(string $address, ReadRule $rule): SafeResponse
    {
        try {
            $response = $this->client->get($address, $rule);
        } catch (SafeHttpException $safeHttpException) {
            throw InputRefused::because(Refusal::Remote, previous: $safeHttpException);
        }

        return $response->isSuccessful() ? $response : throw InputRefused::because(Refusal::Remote);
    }

    private function part(Url $url, int $offset): SafeResponse
    {
        try {
            return $this->client->send('GET', $url, ['Range' => \sprintf('bytes=%d-%d', $offset, $offset + self::PART - 1), 'Accept-Encoding' => 'identity'], '', new ReadRule('audio/*, */*;q=0.5'));
        } catch (SafeHttpException $safeHttpException) {
            throw InputRefused::because(Refusal::Remote, previous: $safeHttpException);
        }
    }

    /**
     * The size of the whole file, from a part that begins where it was asked to.
     *
     * @throws InputRefused when the answer is not that part
     */
    private function sizeOf(SafeResponse $part, int $offset): int
    {
        $sent = \strlen($part->body);

        if (206 !== $part->status || !$part->complete || 0 === $sent
            || 1 !== preg_match('#^bytes (\d{1,18})-(\d{1,18})/(\d{1,18})$#i', (string) $part->header('content-range'), $range)) {
            throw InputRefused::because(Refusal::Remote);
        }

        [, $first, $last, $total] = array_map(intval(...), $range);

        return $first === $offset && $last === $offset + $sent - 1 && $total > $last ? $total : throw InputRefused::because(Refusal::Remote);
    }

    /**
     * @param resource $file
     */
    private function write($file, string $bytes): void
    {
        if (\strlen($bytes) !== @fwrite($file, $bytes)) {
            throw new RuntimeException('The audio file cannot be written.');
        }
    }
}
