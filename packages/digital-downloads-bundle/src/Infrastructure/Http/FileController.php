<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Phil\DigitalDownloads\Delivery;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Exception\DownloadRefused;
use Phil\DigitalDownloads\FileContents;
use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use Phil\PdfWatermark\Mark;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The download a signed link of the page asks for. A file without a mark is served from the storage directory by
 * `BinaryFileResponse`, which hands it to the web server when the application trusts `X-Sendfile`, or read from the
 * application's storage otherwise; a stamped PDF is stamped in memory, and kept in the cache when one is given.
 */
final readonly class FileController
{
    public const string DOWNLOAD = 'phil_digital_downloads_file';

    public function __construct(
        private Downloads $downloads,
        private FileContents $contents,
        private Pages $pages,
        private ?DirectoryFiles $directory = null,
        private ?CacheInterface $stamps = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            $delivery = $this->downloads->deliver($request);
        } catch (DownloadRefused) {
            return $this->pages->render('refused.html.twig', ['message' => 'downloads.refused.link'], Response::HTTP_FORBIDDEN);
        }

        if (!$delivery->mark instanceof Mark && $this->directory instanceof DirectoryFiles) {
            $response = new BinaryFileResponse($this->directory->path($delivery->format->key));
        } else {
            $response = new Response($this->bytes($delivery));
        }

        $response->headers->set('Content-Type', $delivery->format->mediaType);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $delivery->format->filename, $this->fallback($delivery->format->filename)));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return Pages::private($response);
    }

    private function bytes(Delivery $delivery): string
    {
        if (!$delivery->mark instanceof Mark || !$this->stamps instanceof CacheInterface) {
            return $this->contents->of($delivery);
        }

        return $this->stamps->get('phil_digital_downloads.'.$delivery->cacheKey(), fn (): string => $this->contents->of($delivery));
    }

    /**
     * The name in printable ASCII, for the browsers that ignore `filename*`.
     */
    private function fallback(string $filename): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]|[%"\\\\]/u', '_', $filename);

        return '' === trim($ascii, '_. ') ? 'download' : $ascii;
    }
}
