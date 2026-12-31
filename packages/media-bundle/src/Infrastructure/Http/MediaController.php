<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Http;

use Generator;
use Phil\BrowserSecurityBundle\Application\UserContentPolicy;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Application\Xmp\PublicOriginal;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Serves a medium's file and its formats at signed URLs: `/{id}/{version}/original`,
 * `/{id}/{version}/{format}.{type}` and `/{id}/{version}/{format}@{width}.{type}`; a format missing from the storage is
 * rendered there and then. The version is in the path, so a browser keeps a response for a year, or until its URL
 * expires; a signature that does not match, a URL that expired, an old version or an unknown format is a `404`; a storage
 * that fails is a `503`.
 *
 * A shared cache — a CDN, Symfony's `HttpCache` — asks again each time (`s-maxage=0`), with its `ETag`, and
 * gets a `304` without the file being read: a medium deleted, replaced or moved to the trash answers `404` there at
 * once, instead of being served for a year to whoever holds its URL.
 *
 * A file is shown in the browser only when its type cannot carry a script on the site's origin — a raster image, a PDF,
 * the audio and video of browsers —, under its usual name, `audio/wav` for the `audio/x-wav` that PHP finds; any other file, an HTML page among them, is downloaded as `application/octet-stream`, and so are a CSV table,
 * SubRip subtitles, a WebAssembly module and a QuickTime video, whatever their type (`ATTACHMENT_EXTENSIONS`). Every
 * response forbids type sniffing, and every one but a PDF is sandboxed.
 *
 * An image is made whole in memory, to be stripped or purified; any other file is read as a stream, and a part of it
 * when the browser asks for one (`Range`, RFC 9110, 14): a recording is heard before it is all there, and moving inside
 * it asks for no more than what is played.
 *
 * An original image is served stripped of its metadata — EXIF with its GPS position and its thumbnail, XMP, IPTC,
 * comments —, its declared digital source type the only metadata it keeps: see `MediaLibrary::publicOriginal()`.
 *
 * An SVG image is served as `image/svg+xml` when the library has an SVG purifier: purified again the first time it is
 * served, it shows in an `<img>`, where an SVG never runs a script, and stays an attachment, sandboxed, when it is
 * opened directly. Without a purifier, it is downloaded as `application/octet-stream` like any other file.
 *
 * When phil/browser-security-bundle is installed, its policy of user content decides instead: the types it shows
 * inline are shown, the files above aside, every other file is downloaded as `application/octet-stream` — a purified
 * SVG image keeps its type, as an attachment —, and every response carries its headers — its own
 * `Content-Security-Policy`, `nosniff`, the disposition, `Cross-Origin-Resource-Policy`, `Referrer-Policy: no-referrer`.
 */
final readonly class MediaController
{
    /**
     * The media types a browser is let show: none of them runs a script on the site's origin.
     */
    public const array INLINE_TYPES = ['image/avif', 'image/gif', 'image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'audio/aac', 'audio/flac', 'audio/mp4', 'audio/mpeg', 'audio/ogg', 'audio/wav', 'audio/webm', 'video/mp4', 'video/ogg', 'video/webm'];

    /**
     * The files always downloaded, by the extension of their name or by the type found in their bytes, even when the
     * policy of user content shows their type inline: a CSV table or SubRip subtitles is often read as `text/plain`,
     * a WebAssembly module is a program, and a QuickTime video is not one every browser plays.
     */
    public const array ATTACHMENT_EXTENSIONS = ['csv', 'mov', 'srt', 'wasm'];

    public const array ATTACHMENT_TYPES = ['text/csv', 'video/quicktime', 'application/x-subrip', 'text/x-subrip', 'application/wasm'];

    /** The names PHP finds for types that browsers, and the policy of user content, know by another. */
    private const array SERVED_TYPES = [
        'audio/m4a' => 'audio/mp4',
        'audio/mp3' => 'audio/mpeg',
        'audio/vnd.wave' => 'audio/wav',
        'audio/wave' => 'audio/wav',
        'audio/x-flac' => 'audio/flac',
        'audio/x-hx-aac-adts' => 'audio/aac',
        'audio/x-m4a' => 'audio/mp4',
        'audio/x-wav' => 'audio/wav',
        'video/x-m4v' => 'video/mp4',
    ];

    /** The bytes of a file sent at a time. */
    private const int CHUNK = 65_536;

    private const string DOWNLOADED = 'application/octet-stream';

    private const int YEAR = 31_536_000;

    /** Raised when the same file is rendered otherwise, for the caches to let go of what they kept: 2, upright. */
    private const int RENDERING = 2;

    public function __construct(
        private MediaRepository $media,
        private MediaLibrary $library,
        private UrlSigner $signer,
        private ClockInterface $clock,
        private ?UserContentPolicy $userContent = null,
    ) {
    }

    public function original(Request $request, string $id, int $version): Response
    {
        $media = $this->found($request, $id, $version);
        $file = $media->file();
        $type = $this->servedType($file);
        $notModified = $this->notModified($request, $media, $type);

        if ($notModified instanceof Response) {
            return $notModified;
        }

        try {
            $svg = $this->library->purifiedSvg($media);
        } catch (InvalidMedia $invalidMedia) {
            throw $this->refused($invalidMedia);
        }

        if (null !== $svg) {
            return $this->response($request, $media, $svg, MediaLibrary::SVG, $type, HeaderUtils::DISPOSITION_ATTACHMENT);
        }

        $disposition = self::DOWNLOADED === $type ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE;

        try {
            if (\in_array($file->mimeType, PublicOriginal::TYPES, true)) {
                return $this->response($request, $media, $this->library->publicOriginal($media), $type, $type, $disposition);
            }

            $stream = $this->library->readOriginal($media);
        } catch (InvalidMedia $invalidMedia) {
            throw $this->refused($invalidMedia);
        }

        return $this->streamed($request, $media, $stream, $type, $disposition);
    }

    public function format(Request $request, string $id, int $version, string $format, string $type, ?int $width = null): Response
    {
        $media = $this->found($request, $id, $version);

        try {
            // A format no longer declared is not kept alive by a cache's `304`.
            $rendering = $this->library->renderingFormat($media, $format, $type, $width)->fingerprint();
            $notModified = $this->notModified($request, $media, $rendering);

            return $notModified ?? $this->response($request, $media, $this->library->rendered($media, $format, $type, $width), MediaLibrary::TYPES[$type] ?? self::DOWNLOADED, $rendering);
        } catch (InvalidMedia $invalidMedia) {
            throw $this->refused($invalidMedia);
        }
    }

    /**
     * The file as a stream, whole or the part of it asked for.
     *
     * @param resource $stream closed once sent, or here when nothing of it is
     */
    private function streamed(Request $request, Media $media, mixed $stream, string $type, string $disposition): Response
    {
        $known = fstat($stream)['size'] ?? 0;
        $size = 0 < $known ? $known : $media->file()->size;
        $response = new StreamedResponse();
        $this->complete($request, $media, $response, $type, $type, $disposition);
        $response->headers->set('Accept-Ranges', 'bytes');
        $range = $this->range($request, (string) $response->getEtag(), $size);

        if (false === $range) {
            fclose($stream);

            return new Response('', Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, ['Content-Range' => 'bytes */'.$size, 'Cache-Control' => 'no-store']);
        }

        [$first, $last] = $range ?? [0, $size - 1];
        $length = $last - $first + 1;
        $response->headers->set('Content-Length', (string) $length);

        if (null !== $range) {
            $response->setStatusCode(Response::HTTP_PARTIAL_CONTENT);
            $response->headers->set('Content-Range', \sprintf('bytes %d-%d/%d', $first, $last, $size));
        }

        if ($request->isMethod(Request::METHOD_HEAD)) {
            fclose($stream);

            return $response->setChunks([]);
        }

        return $response->setChunks($this->chunks($stream, $first, $length));
    }

    /**
     * The first and the last byte asked for; `null` for the whole file, `false` for a part that starts past its end.
     * Several parts, or a header that cannot be read, get the whole file, as RFC 9110 allows (14.2).
     *
     * @return array{int, int}|false|null
     */
    private function range(Request $request, string $etag, int $size): array|false|null
    {
        $asked = $request->headers->get('Range', '');

        if (!$request->isMethod(Request::METHOD_GET) || 0 === $size || $etag !== $request->headers->get('If-Range', $etag) || 1 !== preg_match('/^bytes=(\d*)-(\d*)$/Di', $asked, $bounds)) {
            return null;
        }

        [, $first, $last] = $bounds;

        if ('' === $first) {
            // The last bytes, as many as asked.
            return match (true) {
                '' === $last => null,
                0 === (int) $last => false,
                default => [max(0, $size - (int) $last), $size - 1],
            };
        }

        if ('' !== $last && (int) $last < (int) $first) {
            return null;
        }

        return (int) $first < $size ? [(int) $first, '' === $last ? $size - 1 : min((int) $last, $size - 1)] : false;
    }

    /**
     * @param resource $stream
     *
     * @return Generator<int, string>
     */
    private function chunks(mixed $stream, int $first, int $length): Generator
    {
        try {
            // A stream that cannot move, as the ones of S3, is read up to the part; some say they can, then warn.
            $skipped = 0 === $first || (stream_get_meta_data($stream)['seekable'] && 0 === @fseek($stream, $first)) ? 0 : $first;

            while (0 < $skipped + $length) {
                $chunk = fread($stream, max(1, min(self::CHUNK, 0 < $skipped ? $skipped : $length)));

                if (false === $chunk || '' === $chunk) {
                    return;
                }

                if (0 < $skipped) {
                    $skipped -= \strlen($chunk);

                    continue;
                }

                $length -= \strlen($chunk);

                yield $chunk;
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * A storage that fails is asked again a minute later, and no cache keeps the answer; a file or a format that is not
     * there is not found.
     */
    private function refused(InvalidMedia $invalidMedia): HttpException
    {
        return $invalidMedia instanceof MediaStorageFailed
            ? new ServiceUnavailableHttpException(60, $invalidMedia->getMessage(), $invalidMedia, headers: ['Cache-Control' => 'no-store'])
            : new NotFoundHttpException($invalidMedia->getMessage(), $invalidMedia);
    }

    private function found(Request $request, string $id, int $version): Media
    {
        if (!$this->signer->verify($request->getPathInfo(), $this->expires($request), $request->query->getString('signature'), $this->now())) {
            throw new NotFoundHttpException('This media URL is not signed, or expired.');
        }

        $media = $this->media->get($id);

        if (!$media instanceof Media || $media->version() !== $version) {
            throw new NotFoundHttpException('There is no such medium, or no such version.');
        }

        return $media;
    }

    /**
     * The type the browser is given: the usual name of the one found in the bytes, or `DOWNLOADED` for a file that is
     * not shown.
     */
    private function servedType(FileInfo $file): string
    {
        if (\in_array(strtolower(pathinfo($file->filename, \PATHINFO_EXTENSION)), self::ATTACHMENT_EXTENSIONS, true) || \in_array($file->mimeType, self::ATTACHMENT_TYPES, true)) {
            return self::DOWNLOADED;
        }

        $type = self::SERVED_TYPES[$file->mimeType] ?? $file->mimeType;

        return $this->userContent?->isInline($type) ?? \in_array($type, self::INLINE_TYPES, true) ? $type : self::DOWNLOADED;
    }

    private function response(Request $request, Media $media, string $contents, string $mimeType, string $variant, ?string $disposition = null): Response
    {
        $response = new Response($contents);
        $this->complete($request, $media, $response, $mimeType, $variant, $disposition);

        return $response;
    }

    /**
     * Gives the response its type, its policy and its cache.
     *
     * @param string      $variant     what tells it from another response at the same path: the type the file itself is
     *                                 served as, or the fingerprint of the format
     * @param string|null $disposition of the file itself, with the name it was sent under in `filename*` and its ASCII
     *                                 slug for the browsers that ignore it
     */
    private function complete(Request $request, Media $media, Response $response, string $mimeType, string $variant, ?string $disposition): void
    {
        $file = $media->file();
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if (null !== $disposition) {
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $file->filename, $file->safeFilename()));
        }

        // A browser's PDF viewer does not open a sandboxed document; a PDF's own scripts never reach the origin.
        if ('application/pdf' !== $mimeType) {
            $response->headers->set('Content-Security-Policy', 'sandbox');
        }

        if ($this->userContent instanceof UserContentPolicy) {
            $this->userContent->apply($response, null === $disposition ? null : $file->filename);
        }

        $this->cached($request, $media, $response, $variant);
    }

    /**
     * The `304` that answers a cache which already holds the file of this path, before the file is read.
     */
    private function notModified(Request $request, Media $media, string $variant): ?Response
    {
        $response = $this->cached($request, $media, new Response(), $variant);

        return $response->isNotModified($request) ? $response : null;
    }

    private function cached(Request $request, Media $media, Response $response, string $variant): Response
    {
        $expires = $this->expires($request);
        // A URL that expires is not kept past that moment, by a browser or by a shared cache.
        $response->setMaxAge(null === $expires ? self::YEAR : max(0, min(self::YEAR, $expires - $this->now())));
        // Public, but a shared cache asks the origin each time, so that a medium gone from the library is gone from it
        // too; s-maxage implies proxy-revalidate (RFC 9111, 5.2.2.10).
        $response->setSharedMaxAge(0);
        $response->headers->addCacheControlDirective('immutable');
        // The version is in the path; the focal point, the declared source type, the type the file itself is served as, the
        // configuration of the format and the rendering itself change without it.
        $state = [self::RENDERING, $request->getPathInfo(), $media->focalPoint(), $media->digitalSourceType(), $media->aiDisclosure()->value, $variant];
        $response->setEtag(hash('xxh128', json_encode($state, \JSON_THROW_ON_ERROR)));

        if (null !== $expires) {
            // Without it, a cache may serve a stale copy past the expiry, on an error of the origin (RFC 9111, 4.2.4).
            $response->headers->addCacheControlDirective('must-revalidate');
        }

        return $response;
    }

    /**
     * @throws NotFoundHttpException when the expiry is not written as the signer writes it: `+17` or `017` would sign
     *                               other URLs, other keys of a cache, with the signature of `17`
     */
    private function expires(Request $request): ?int
    {
        if (!$request->query->has('expires')) {
            return null;
        }

        $expires = $request->query->getString('expires');

        return 1 === preg_match('/^[1-9]\d{0,17}$/D', $expires) ? (int) $expires : throw new NotFoundHttpException('This media URL is not signed, or expired.');
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
