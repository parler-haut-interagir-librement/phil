<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Http;

use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\Exception\ArchiveFailed;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\PressKitArchive;
use Phil\PressKitBundle\Application\PressKits;
use Phil\PressKitBundle\Application\ShownPressKit;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;
use Twig\Environment;

/**
 * The public pages of a published kit: the kit, its archive, and the files of the media it names. A kit not published,
 * or a medium it does not name, answers 404, as one that does not exist.
 */
final readonly class PressKitController
{
    public const string PAGE = 'phil_press_kit_page';

    public const string ARCHIVE = 'phil_press_kit_archive';

    public const string FILE = 'phil_press_kit_file';

    /** How long a browser or a proxy may keep a page or a file, in seconds. */
    private const int MAX_AGE = 300;

    public function __construct(
        private PressKits $kits,
        private PressKitArchive $archive,
        private KitFiles $files,
        private Environment $twig,
        private string $template = '@PhilPressKit/page.html.twig',
    ) {
    }

    public function page(string $key): Response
    {
        $shown = $this->shown($key);

        return $this->cached(new Response($this->twig->render($this->template, ['press_kit' => $shown])));
    }

    public function archive(string $key): Response
    {
        $shown = $this->shown($key);
        $path = tempnam(sys_get_temp_dir(), 'phil-press-kit-');

        if (false === $path) {
            throw ArchiveFailed::unwritable(sys_get_temp_dir());
        }

        try {
            $this->archive->write($shown, $path);
        } catch (Throwable $throwable) {
            unlink($path);

            throw $throwable;
        }

        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'application/zip']);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $key.'-press-kit.zip');
        $response->deleteFileAfterSend();

        return $this->cached($response);
    }

    public function file(string $key, string $medium): Response
    {
        $file = $this->kits->shows($key, $medium) ? $this->files->file($medium) : null;

        if (!$file instanceof KitFile) {
            throw new NotFoundHttpException('No published press kit shows this file.');
        }

        $response = new Response($file->contents, headers: [
            'Content-Type' => $file->mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $file->isInline() ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $file->safeName(),
        ));

        return $this->cached($response);
    }

    private function shown(string $key): ShownPressKit
    {
        return $this->kits->shown($key) ?? throw new NotFoundHttpException(\sprintf('No press kit "%s" is published.', $key));
    }

    private function cached(Response $response): Response
    {
        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);

        return $response;
    }
}
