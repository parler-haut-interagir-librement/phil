<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\Text;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\Exception\TimedTextException;
use Phil\TimedText\Limits;
use Phil\TimedText\Track;
use Phil\TimedText\TranscriptFormat;

/**
 * Keeps the transcripts and the chapters of an episode, read from any format of `phil/timed-text`.
 */
final readonly class EpisodeTexts
{
    /** The largest transcript, as it comes and as it is kept. */
    public const int MAX_TRANSCRIPT_BYTES = 4_194_304;

    public const int MAX_CHAPTERS_BYTES = 1_048_576;

    public const int MAX_CHAPTERS = 1_000;

    public function __construct(
        private EpisodeRepository $episodes,
    ) {
    }

    /**
     * Keeps a transcript in place of the one in the same language. The styles and the comments of a WebVTT file, which
     * may hold remarks not meant for listeners, are left out.
     *
     * @param string $language a BCP 47 language tag, `fr-CA`
     * @param bool   $captions whether it also writes the sounds, `[a bell rings]`, for who does not hear them; the feed
     *                         then says `rel="captions"`
     *
     * @throws InputRefused when the text does not follow its format, is empty or is too large
     * @throws NotFound
     */
    public function saveTranscript(string $episode, string $language, string $content, TranscriptFormat $format, bool $captions = false): void
    {
        try {
            $track = $format->reader(new Limits(maxBytes: self::MAX_TRANSCRIPT_BYTES))->read($content);

            if ($track->isEmpty()) {
                throw InputRefused::because(Refusal::TimedTextEmpty);
            }

            $webVtt = TranscriptFormat::WebVtt->writer()->write(new Track($track->cues, $track->regions));
            // Escaped, a text may outgrow the limits of a cue: read back here, it cannot fail on the page later.
            TranscriptFormat::WebVtt->reader()->read($webVtt);
        } catch (TimedTextException $timedTextException) {
            throw InputRefused::because(Refusal::TimedText, previous: $timedTextException);
        }

        if (\strlen($webVtt) > self::MAX_TRANSCRIPT_BYTES) {
            throw InputRefused::because(Refusal::TimedText);
        }

        $this->episodes->saveTranscript(new Transcript($episode, $language, $webVtt, $captions));
    }

    public function removeTranscript(string $episode, string $language): bool
    {
        return $this->episodes->removeTranscript($episode, strtolower(Text::language($language)));
    }

    /**
     * Keeps chapters in place of those the episode has.
     *
     * @throws InputRefused when the text does not follow its format, has no chapter or is too large
     * @throws NotFound
     */
    public function saveChapters(string $episode, string $content, ChapterFormat $format): void
    {
        try {
            $chapters = $format->reader(new Limits(maxBytes: self::MAX_CHAPTERS_BYTES, maxCues: self::MAX_CHAPTERS))->read($content);
        } catch (TimedTextException $timedTextException) {
            throw InputRefused::because(Refusal::TimedText, previous: $timedTextException);
        }

        if (0 === $chapters->count()) {
            throw InputRefused::because(Refusal::TimedTextEmpty);
        }

        $this->episodes->saveChapters(new Chapters($episode, ChapterFormat::Json->writer()->write($chapters)));
    }

    public function removeChapters(string $episode): bool
    {
        return $this->episodes->removeChapters($episode);
    }
}
