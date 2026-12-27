<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Slides sent as a download, never shown in the page's origin: a file of someone else is not to be trusted.
 *
 * @internal
 */
final class SlidesResponse
{
    public static function of(TalkSlides $files, Slides $slides): StreamedResponse
    {
        $stream = $files->read($slides) ?? throw new NotFoundHttpException();
        $name = trim(preg_replace('/[\/\\\\%\p{C}]+/u', '-', $slides->label) ?? '', '-. ');
        $name = ('' === $name ? 'slides' : $name).'.'.pathinfo((string) $slides->file, \PATHINFO_EXTENSION);

        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => (string) $slides->mimeType,
            'Content-Length' => (string) $slides->size,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, preg_replace('/[^\x20-\x7e]+/', '-', $name) ?? ''),
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
