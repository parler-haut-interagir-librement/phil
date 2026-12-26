<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use DateTimeImmutable;
use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Application\View\EpisodePage;
use Phil\PodcastBundle\Application\View\PodcastPage;
use Phil\PodcastBundle\Application\View\ShownChapter;
use Phil\PodcastBundle\Application\View\ShownEpisode;
use Phil\PodcastBundle\Application\View\ShownTranscript;
use Phil\PodcastBundle\Application\View\TranscriptPart;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\TimedText\Chapter;
use Phil\TimedText\Cue;
use Phil\TimedText\Timecode;
use Phil\TimedText\Track;

/**
 * What the pages of a podcast show to who asks, through the gate.
 */
final readonly class PodcastPages
{
    private const int PART = 60_000;

    public function __construct(
        private EpisodeGate $gate,
        private PodcastUrls $urls,
        private int $perPage,
    ) {
    }

    /**
     * @return PodcastPage|null null when there is no such podcast, or no such page of it
     */
    public function podcast(string $slug, int $page = 1): ?PodcastPage
    {
        $podcast = $this->gate->podcast($slug);

        if (!$podcast instanceof Podcast) {
            return null;
        }

        $subscriber = $this->gate->isSubscriber($podcast);
        $pages = max(1, (int) ceil($this->gate->count($podcast, $subscriber) / $this->perPage));

        if ($page < 1 || $page > $pages) {
            return null;
        }

        $episodes = [];
        $details = $podcast->details();

        // A story is heard from its beginning.
        foreach ($this->gate->episodes($podcast, $subscriber, $this->perPage, ($page - 1) * $this->perPage, ShowType::Serial === $details->type) as $episode) {
            $shown = $this->shown($podcast, $episode);

            if ($shown instanceof ShownEpisode) {
                $episodes[] = $shown;
            }
        }

        return new PodcastPage($podcast->slug, $details, $podcast->movedTo() ?? $this->urls->feed($podcast->slug), $episodes, $page, $pages, $subscriber);
    }

    public function episode(string $podcast, string $episode): ?EpisodePage
    {
        $open = $this->gate->open($podcast, $episode);

        if (!$open instanceof OpenEpisode) {
            return null;
        }

        $shown = $this->shown($open->podcast, $open->episode);

        if (!$shown instanceof ShownEpisode) {
            return null;
        }

        $details = $open->podcast->details();

        return new EpisodePage(
            $open->podcast->slug,
            $details,
            $this->urls->show($open->podcast->slug),
            $open->podcast->movedTo() ?? $this->urls->feed($open->podcast->slug),
            $shown,
            [] === $shown->details->persons ? $details->persons : $shown->details->persons,
            $this->chapters($open, $shown->audioUrl),
            $this->transcripts($open, $details->language),
            $open->isPrivate(),
        );
    }

    private function shown(Podcast $podcast, Episode $episode): ?ShownEpisode
    {
        $audio = $episode->audio();
        $publishedAt = $episode->publishedAt();

        return !$audio instanceof AudioFile || !$publishedAt instanceof DateTimeImmutable ? null : new ShownEpisode(
            $episode->id,
            $episode->details(),
            $publishedAt,
            Timecode::formatClock($audio->duration),
            Timecode::formatDuration($audio->duration),
            $this->urls->episode($podcast, $episode),
            $this->urls->audio($podcast, $episode),
            $audio->format->mediaType(),
        );
    }

    /**
     * @return list<ShownChapter>
     */
    private function chapters(OpenEpisode $open, string $audioUrl): array
    {
        return array_map(static fn (Chapter $chapter): ShownChapter => new ShownChapter(
            $chapter->title,
            Timecode::formatClock($chapter->start),
            Timecode::formatDuration($chapter->start),
            $audioUrl.'#t='.Timecode::toSeconds($chapter->start),
            $chapter->url?->toString(),
        ), $this->gate->chapters($open)?->tableOfContents() ?? []);
    }

    /**
     * Every transcript by its files; the text of the one in the language of the podcast, else of the first.
     *
     * @return list<ShownTranscript>
     */
    private function transcripts(OpenEpisode $open, string $language): array
    {
        $languages = $this->gate->transcriptLanguages($open);
        $whole = \in_array(strtolower($language), $languages, true) ? strtolower($language) : ($languages[0] ?? null);
        $transcripts = [];

        foreach ($languages as $one) {
            $files = [];

            foreach (PodcastFeed::TRANSCRIPT_FORMATS as $format) {
                $files[$format->extension()] = $this->urls->transcript($open->podcast, $open->episode, $one, $format);
            }

            $track = $one === $whole ? $this->gate->transcript($open, $one) : null;
            $transcripts[] = new ShownTranscript($one, $files, $track instanceof Track ? $this->parts($track) : []);
        }

        return $transcripts;
    }

    /**
     * @return list<TranscriptPart>
     */
    private function parts(Track $track): array
    {
        $parts = [];
        $texts = [];
        $first = null;

        foreach ($track->cues as $cue) {
            if ($first instanceof Cue && (($cue->speaker() ?? $first->speaker()) !== $first->speaker() || $cue->start - $first->start >= self::PART)) {
                $parts[] = $this->part($first, $texts);
                $texts = [];
                $first = null;
            }

            $first ??= $cue;
            $texts[] = trim(str_replace("\n", ' ', $cue->plainText()));
        }

        if ($first instanceof Cue) {
            $parts[] = $this->part($first, $texts);
        }

        return $parts;
    }

    /**
     * @param list<string> $texts
     */
    private function part(Cue $first, array $texts): TranscriptPart
    {
        return new TranscriptPart($first->speaker(), Timecode::formatClock($first->start), Timecode::formatDuration($first->start), implode(' ', $texts));
    }
}
