<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Http;

use Phil\BrowserSecurityBundle\Application\UserContentPolicy;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves a medium's file and its formats at signed URLs: `/{id}/{version}/original`,
 * `/{id}/{version}/{format}.{type}` and `/{id}/{version}/{format}@{width}.{type}`; a format missing from the storage is
 * rendered there and then. The version is in the path, so a browser keeps a response for a year, or until its URL
 * expires; a signature that does not match, a URL that expired, an old version or an unknown format is a `404`.
 *
 * A shared cache — a CDN, Symfony's `HttpCache` — asks again each time (`s-maxage=0`), with its `ETag`, and
 * gets a `304` without the file being read: a medium deleted, replaced or moved to the trash answers `404` there at
 * once, instead of being served for a year to whoever holds its URL.
 *
 * A file is shown in the browser only when its type cannot carry a script on the site's origin — a raster image or a
 * PDF —; any other file, an HTML page among them, is downloaded as `application/octet-stream`, and so are a CSV table,
 * SubRip subtitles, a WebAssembly module and a QuickTime video, whatever their type (`ATTACHMENT_EXTENSIONS`). Every
 * response forbids type sniffing, and every one but a PDF is sandboxed.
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
    public const array INLINE_TYPES = ['image/avif', 'image/gif', 'image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * The files always downloaded, by the extension of their name or by the type found in their bytes, even when the
     * policy of user content shows their type inline: a CSV table or SubRip subtitles is often read as `text/plain`,
     * a WebAssembly module is a program, and a QuickTime video is not one every browser plays.
     */
    public const array ATTACHMENT_EXTENSIONS = ['csv', 'mov', 'srt', 'wasm'];

    public const array ATTACHMENT_TYPES = ['text/csv', 'video/quicktime', 'application/x-subrip', 'text/x-subrip', 'application/wasm'];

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
        $notModified = $this->notModified($request, $media);

        if ($notModified instanceof Response) {
            return $notModified;
        }

        $file = $media->file();

        try {
            $svg = $this->library->purifiedSvg($media);
        } catch (InvalidMedia $invalidMedia) {
            throw new NotFoundHttpException($invalidMedia->getMessage(), $invalidMedia);
        }

        if (null !== $svg) {
            return $this->response($request, $media, $svg, MediaLibrary::SVG, ['Content-Disposition' => $this->disposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file)], $file->filename);
        }

        try {
            $contents = $this->library->publicOriginal($media);
        } catch (InvalidMedia $invalidMedia) {
            throw new NotFoundHttpException($invalidMedia->getMessage(), $invalidMedia);
        }

        $inline = !$this->downloaded($file) && ($this->userContent?->isInline($file->mimeType) ?? \in_array($file->mimeType, self::INLINE_TYPES, true));
        $disposition = $this->disposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $file);

        return $this->response($request, $media, $contents, $inline ? $file->mimeType : 'application/octet-stream', ['Content-Disposition' => $disposition], $file->filename);
    }

    public function format(Request $request, string $id, int $version, string $format, string $type, ?int $width = null): Response
    {
        $media = $this->found($request, $id, $version);

        try {
            // A format no longer declared is not kept alive by a cache's `304`.
            $this->library->renderingFormat($media, $format, $type, $width);
            $notModified = $this->notModified($request, $media);

            return $notModified ?? $this->response($request, $media, $this->library->rendered($media, $format, $type, $width), MediaLibrary::TYPES[$type] ?? 'application/octet-stream');
        } catch (InvalidMedia $invalidMedia) {
            throw new NotFoundHttpException($invalidMedia->getMessage(), $invalidMedia);
        }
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

    private function downloaded(FileInfo $file): bool
    {
        return \in_array(strtolower(pathinfo($file->filename, \PATHINFO_EXTENSION)), self::ATTACHMENT_EXTENSIONS, true)
            || \in_array($file->mimeType, self::ATTACHMENT_TYPES, true);
    }

    /**
     * The name the file was sent under, in `filename*`, and its ASCII slug for the browsers that ignore it.
     */
    private function disposition(string $disposition, FileInfo $file): string
    {
        return HeaderUtils::makeDisposition($disposition, $file->filename, $file->safeFilename());
    }

    /**
     * @param array<string, string> $headers
     * @param string|null           $filename the name the browser saves the file under, with the policy of user content
     */
    private function response(Request $request, Media $media, string $contents, string $mimeType, array $headers = [], ?string $filename = null): Response
    {
        $headers = ['Content-Type' => $mimeType, 'X-Content-Type-Options' => 'nosniff', ...$headers];

        // A browser's PDF viewer does not open a sandboxed document; a PDF's own scripts never reach the origin.
        if ('application/pdf' !== $mimeType) {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        $response = new Response($contents, Response::HTTP_OK, $headers);

        if ($this->userContent instanceof UserContentPolicy) {
            $this->userContent->apply($response, $filename);
        }

        return $this->cached($request, $media, $response);
    }

    /**
     * The `304` that answers a cache which already holds the file of this path, before the file is read.
     */
    private function notModified(Request $request, Media $media): ?Response
    {
        $response = $this->cached($request, $media, new Response());

        return $response->isNotModified($request) ? $response : null;
    }

    private function cached(Request $request, Media $media, Response $response): Response
    {
        $expires = $this->expires($request);
        // A URL that expires is not kept past that moment, by a browser or by a shared cache.
        $response->setMaxAge(null === $expires ? self::YEAR : max(0, min(self::YEAR, $expires - $this->now())));
        // Public, but a shared cache asks the origin each time, so that a medium gone from the library is gone from it
        // too; s-maxage implies proxy-revalidate (RFC 9111, 5.2.2.10).
        $response->setSharedMaxAge(0);
        $response->headers->addCacheControlDirective('immutable');
        // The version is in the path; the focal point, the declared source type and the rendering itself change without it.
        $response->setEtag(hash('xxh128', json_encode([self::RENDERING, $request->getPathInfo(), $media->focalPoint(), $media->digitalSourceType(), $media->aiDisclosure()->value], \JSON_THROW_ON_ERROR)));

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
