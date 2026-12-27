<?php

declare(strict_types=1);

namespace Phil\PagedMedia\Gotenberg;

use Phil\PagedMedia\Gotenberg\Exception\InvalidRequest;
use Phil\PagedMedia\Gotenberg\Exception\ServiceUnavailable;
use SplFileObject;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * What a route that produces files answered: one file — a PDF, an image, a text — or a ZIP of several, read whole or
 * streamed to a file; or nothing yet, when a webhook receives the result. It carries the remediation counts when a
 * `remediate` stage ran.
 */
final readonly class Result
{
    /**
     * @param string|null $filename   the result's name, from `Content-Disposition`
     * @param string|null $trace      the request's identifier in Gotenberg's logs
     * @param string|null $version    the version of Gotenberg that answered
     * @param int|null    $residual   after `remediate`: the violations left, `0` when every document conforms
     * @param int|null    $rolledBack after `remediate`: the fixes undone because they lost pages, text or images
     */
    public function __construct(
        private HttpClientInterface $client,
        private ResponseInterface $response,
        public bool $deferred,
        public string $contentType,
        public ?string $filename,
        public ?string $trace,
        public ?string $version,
        public ?int $residual,
        public ?int $rolledBack,
    ) {
    }

    /**
     * @internal
     */
    public static function from(HttpClientInterface $client, ResponseInterface $response): self
    {
        $headers = $response->getHeaders();
        $header = static fn (string $name): ?string => $headers[$name][0] ?? null;
        $count = static fn (string $name): ?int => null !== $header($name) && ctype_digit($header($name)) ? (int) $header($name) : null;

        return new self(
            $client,
            $response,
            204 === $response->getStatusCode(),
            $header('content-type') ?? '',
            self::filename($header('content-disposition') ?? ''),
            $header('gotenberg-trace'),
            $header('gotenberg-version'),
            $count('gotenberg-remediation-residual'),
            $count('gotenberg-remediation-rolled-back'),
        );
    }

    /**
     * Whether several files came back in a ZIP.
     */
    public function isZip(): bool
    {
        return str_starts_with($this->contentType, 'application/zip');
    }

    /**
     * After `remediate`: whether every document conforms to every profile; null when no remediation ran.
     */
    public function conforms(): ?bool
    {
        return null === $this->residual ? null : 0 === $this->residual;
    }

    /**
     * The result's bytes; empty for a deferred result.
     */
    public function contents(): string
    {
        try {
            return $this->response->getContent();
        } catch (ExceptionInterface $exception) {
            throw ServiceUnavailable::unreachable($this->url(), $exception);
        }
    }

    /**
     * Writes the result to a file as it arrives, without holding it whole in memory. The file takes its place at the
     * path once its last byte is written, readable and writable by its owner only: a file already at the path is
     * replaced then, and stays as it was when the transfer or the disk fails.
     *
     * @throws ServiceUnavailable when the transfer is cut short
     * @throws InvalidRequest     when the file cannot be written
     */
    public function saveTo(string $path): void
    {
        $temporary = $this->temporary($path);

        try {
            $file = new SplFileObject($temporary, 'w');

            foreach ($this->client->stream($this->response) as $chunk) {
                $content = $chunk->getContent();

                // A full disk cuts the write short with a notice only.
                if (\strlen($content) !== @$file->fwrite($content)) {
                    throw $this->unwritable($path);
                }
            }

            if (!$this->isAt($temporary, $file) || !@rename($temporary, $path)) {
                throw $this->unwritable($path);
            }
        } catch (ExceptionInterface $exception) {
            throw ServiceUnavailable::unreachable($this->url(), $exception);
        } finally {
            // Nothing is left there once the file is renamed.
            @unlink($temporary);
        }
    }

    /**
     * An empty file beside the path, so that it is renamed on the same disk: tempnam() creates it with mode 0600
     * whatever the umask.
     */
    private function temporary(string $path): string
    {
        $directory = realpath(\dirname($path));
        $temporary = false === $directory ? false : @tempnam($directory, '.gotenberg-');

        // tempnam() falls back on the system's temporary directory when it cannot create the file here.
        if (false !== $temporary && \dirname($temporary) === $directory) {
            return $temporary;
        }

        if (\is_string($temporary)) {
            @unlink($temporary);
        }

        throw $this->unwritable($path);
    }

    /**
     * Whether the path still names the file opened, and not another one put there while it was written.
     */
    private function isAt(string $path, SplFileObject $file): bool
    {
        $named = @lstat($path);
        $opened = $file->fstat();

        return \is_array($named) && [$named['dev'], $named['ino']] === [$opened['dev'], $opened['ino']];
    }

    private function unwritable(string $path): InvalidRequest
    {
        return InvalidRequest::because(\sprintf('The file "%s" cannot be written.', $path));
    }

    private function url(): string
    {
        $url = $this->response->getInfo('url');

        return \is_string($url) ? $url : '';
    }

    /**
     * The name a `Content-Disposition` header gives: the UTF-8 `filename*` when there is one, else `filename`.
     */
    private static function filename(string $disposition): ?string
    {
        $plain = null;

        foreach (explode(';', $disposition) as $parameter) {
            [$key, $value] = array_map(trim(...), explode('=', $parameter, 2)) + ['', ''];

            if ('filename*' === strtolower($key) && str_starts_with(strtolower($value), "utf-8''")) {
                return rawurldecode(substr($value, 7));
            }

            if ('filename' === strtolower($key)) {
                $plain = trim($value, '"');
            }
        }

        return $plain;
    }
}
