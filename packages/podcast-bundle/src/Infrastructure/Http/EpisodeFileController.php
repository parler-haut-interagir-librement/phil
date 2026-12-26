<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Phil\PodcastBundle\Application\Contract\AudioStorage;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\OpenEpisode;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\ChapterList;
use Phil\TimedText\Track;
use Phil\TimedText\TranscriptFormat;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The files of an episode: its audio, by parts when a player asks for one, its chapters and its transcripts. Each goes
 * through the gate, with the token of a private feed or without.
 */
final readonly class EpisodeFileController
{
    /**
     * @param int $maxAge how long the caches keep the chapters and the transcripts of a public episode, in seconds
     */
    public function __construct(
        private EpisodeGate $gate,
        private AudioStorage $storage,
        private Downloads $downloads,
        private int $maxAge,
    ) {
    }

    public function audio(Request $request, string $podcast, string $episode, #[SensitiveParameter] ?string $token = null): Response
    {
        $open = $this->open($podcast, $episode, $token);
        $audio = $open->episode->audio() ?? throw new NotFoundHttpException();
        $response = null === $audio->url ? $this->kept($audio, $open) : new RedirectResponse($audio->url);
        // Never kept by a shared cache, which would answer in place of the count.
        FileHeaders::apply($response, $open->isPrivate(), null !== $token, 0);

        if (!$response->isNotModified($request) && $request->isMethod('GET')) {
            $this->downloads->record($open->episode, $this->requestedBytes($request, $audio->bytes), $request->getClientIp(), (string) $request->headers->get('User-Agent'));
        }

        return $response;
    }

    public function chapters(Request $request, string $podcast, string $episode, #[SensitiveParameter] ?string $token = null): Response
    {
        $open = $this->open($podcast, $episode, $token);
        $chapters = $this->gate->chapters($open);

        if (!$chapters instanceof ChapterList) {
            throw new NotFoundHttpException();
        }

        return $this->text($request, $open, ChapterFormat::Json->writer()->write($chapters), ChapterFormat::Json->value);
    }

    public function transcript(Request $request, string $podcast, string $episode, string $language, string $extension, #[SensitiveParameter] ?string $token = null): Response
    {
        $open = $this->open($podcast, $episode, $token);
        $track = $this->gate->transcript($open, $language);
        $format = match ($extension) {
            'vtt' => TranscriptFormat::WebVtt,
            'srt' => TranscriptFormat::Srt,
            'json' => TranscriptFormat::Json,
            default => throw new NotFoundHttpException(),
        };

        if (!$track instanceof Track) {
            throw new NotFoundHttpException();
        }

        return $this->text($request, $open, $format->writer()->write($track), PodcastFeed::transcriptType($format).(TranscriptFormat::Json === $format ? '' : '; charset=UTF-8'));
    }

    private function open(string $podcast, string $episode, #[SensitiveParameter] ?string $token): OpenEpisode
    {
        return $this->gate->open($podcast, $episode, $token) ?? throw new NotFoundHttpException();
    }

    private function kept(AudioFile $audio, OpenEpisode $open): BinaryFileResponse
    {
        $key = (string) $audio->key;
        $response = new BinaryFileResponse(
            $this->storage->path($key) ?? throw new NotFoundHttpException(),
            headers: ['Content-Type' => $audio->format->mediaType()],
        );
        $response->setEtag(hash('xxh128', $key));

        return $response->setContentDisposition(HeaderUtils::DISPOSITION_INLINE, $open->episode->slug.'.'.$audio->format->extension());
    }

    private function text(Request $request, OpenEpisode $open, string $content, string $type): Response
    {
        $response = new Response($content, Response::HTTP_OK, ['Content-Type' => $type]);
        FileHeaders::apply($response, $open->isPrivate(), null !== $open->token, $this->maxAge);
        $response->setEtag(hash('xxh128', $content));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * How much of the audio a request asks for: a player often begins with a byte or two, to learn the size.
     */
    private function requestedBytes(Request $request, int $size): int
    {
        if (1 !== preg_match('/^bytes=(?!-$)(\d*)-(\d*)$/i', (string) $request->headers->get('Range'), $range)) {
            return $size;
        }

        if ('' === $range[1]) {
            return min($size, (int) $range[2]);
        }

        // An end before the start makes no range: the whole file is sent.
        if ('' !== $range[2] && (int) $range[2] < (int) $range[1]) {
            return $size;
        }

        $end = '' === $range[2] ? $size - 1 : min((int) $range[2], $size - 1);

        return $end - (int) $range[1] + 1;
    }
}
