<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use Phil\PodcastBundle\Application\Contract\RemoteFiles;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\Slug\InvalidSlug;
use Phil\Slug\TransliteratingSlugger;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

/**
 * Imports a podcast from its feed on another host: its `podcast:guid`, and each episode with its `guid`, its date, its
 * season and its number, so that no application takes one for a new episode. Each step may be repeated: what is already
 * here is left as it is.
 *
 * It checks no right, and cannot tell whose podcast it is: the application lets in only who may publish it. It
 * dispatches no `EpisodePublished`: the episodes are not new.
 */
final readonly class PodcastImport
{
    public const int MAX_FEED_BYTES = 8_388_608;

    /** The most pages of a feed read, when its host cuts it in several. */
    public const int MAX_PAGES = 50;

    public const int MAX_ITEMS = 5_000;

    /** The formats of a transcript, the one that keeps the most first. */
    private const array TRANSCRIPTS = [TranscriptFormat::WebVtt, TranscriptFormat::Json, TranscriptFormat::Srt, TranscriptFormat::Html];

    /**
     * @param int $maxBytes the largest audio file copied
     */
    public function __construct(
        private RemoteFiles $files,
        private PodcastRepository $podcasts,
        private EpisodeRepository $episodes,
        private EpisodeAudio $audio,
        private EpisodeTexts $texts,
        private ClockInterface $clock,
        private int $maxBytes,
        private FeedReader $reader = new FeedReader(),
    ) {
    }

    /**
     * Reads the feed, all its pages, and changes nothing here.
     *
     * @throws InputRefused when the feed does not answer, is not the one of a podcast, or is too large
     */
    public function read(string $address): RemoteFeed
    {
        $address = Text::address($address);
        $feed = $this->page($address);
        $seen = [$address];

        while (null !== $feed->next) {
            $next = Text::address($feed->next);

            if (\in_array($next, $seen, true)) {
                break;
            }

            if (\count($seen) >= self::MAX_PAGES || \count($feed->items) > self::MAX_ITEMS) {
                throw InputRefused::because(Refusal::TooMany, ['%max%' => self::MAX_ITEMS]);
            }

            $seen[] = $next;
            $feed = $feed->followedBy($this->page($next));
        }

        return \count($feed->items) <= self::MAX_ITEMS ? $feed : throw InputRefused::because(Refusal::TooMany, ['%max%' => self::MAX_ITEMS]);
    }

    /**
     * Creates the podcast, without its episodes; or finds the one already created from this feed under this slug.
     *
     * @param ShowDetails|null $details what the podcast says of itself, in place of what the feed says
     *
     * @throws InputRefused when the feed is locked by its host, lacks what a podcast needs, or the slug is taken
     */
    public function create(string $slug, RemoteFeed $feed, ?ShowDetails $details = null): Podcast
    {
        $kept = $this->podcasts->bySlug(Text::slug($slug));

        if ($kept instanceof Podcast) {
            return $kept->movedFrom === $feed->address ? $kept : throw InputRefused::because(Refusal::SlugTaken);
        }

        if ($feed->locked) {
            throw InputRefused::because(Refusal::FeedLocked);
        }

        $podcast = new Podcast(
            Uuid::v7()->toRfc4122(),
            $slug,
            $feed->guid ?? Podcasts::guidOf($feed->address),
            $details ?? $feed->details ?? throw InputRefused::because(Refusal::FeedIncomplete),
            $this->clock->now(),
            $feed->address,
        );
        $this->podcasts->add($podcast);

        return $podcast;
    }

    /**
     * Adds an episode, published at its date, its audio still at its address there; `copy()` then brings it here.
     *
     * @throws InputRefused when the size or the duration of its audio is not known
     * @throws NotFound     when the podcast does not exist
     */
    public function add(string $podcast, RemoteItem $item): ImportedEpisode
    {
        $show = $this->podcasts->get($podcast) ?? throw NotFound::of('podcast');
        // The same item always has the same identifier here: a second import finds it, and two at once cannot both add it.
        $id = Uuid::v5(Uuid::fromString($show->id), $item->guid)->toRfc4122();
        $kept = $this->episodes->get($id);

        if ($kept instanceof Episode) {
            return new ImportedEpisode($kept, false);
        }

        $now = $this->clock->now();
        $audio = AudioFile::elsewhere(
            $item->audio,
            $item->format,
            $item->bytes ?? $this->files->size($item->audio) ?? throw InputRefused::because(Refusal::AudioSize),
            $item->duration ?? throw InputRefused::because(Refusal::AudioDuration),
        );
        $episode = new Episode($id, $show->id, $this->slug($show, $id, $item), $item->details, $now, $item->guid);
        $episode->record($audio, $now);
        $episode->publish($item->publishedAt, $now);

        $this->episodes->add($episode);

        return new ImportedEpisode($episode, true);
    }

    /**
     * Brings here the audio, the transcripts and the chapters of an episode, where they are not yet. The audio changed
     * here since the import stays.
     *
     * @return list<Refusal> why a transcript or the chapters stayed there; empty when nothing is missing
     *
     * @throws InputRefused when the audio cannot be read, or is too large; the episode keeps the address it has
     * @throws NotFound
     */
    public function copy(string $episode, RemoteItem $item): array
    {
        $found = $this->episodes->get($episode) ?? throw NotFound::of('episode');

        if ($found->audio()?->url === $item->audio) {
            $this->copyAudio($found, $item);
        }

        $language = $this->podcasts->get($found->podcast)?->details()->language ?? throw NotFound::of('podcast');

        return [...$this->copyTranscripts($found, $item, $language), ...$this->copyChapters($found, $item)];
    }

    private function page(string $address): RemoteFeed
    {
        return $this->reader->read($this->files->read($address, self::MAX_FEED_BYTES), $address);
    }

    private function copyAudio(Episode $episode, RemoteItem $item): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-podcast-');

        if (false === $path) {
            throw new RuntimeException('No temporary file can be created.');
        }

        try {
            $this->files->download($item->audio, $path, $this->maxBytes);
            $this->audio->keep($episode->id, $path, $item->duration);
        } finally {
            @unlink($path);
        }
    }

    /**
     * One transcript per language, the first that can be read. One whose language is written but cannot be read stays
     * there: under the language of the podcast, it would take the place of another.
     *
     * @return list<Refusal>
     */
    private function copyTranscripts(Episode $episode, RemoteItem $item, string $language): array
    {
        $offered = [];
        $missing = [];

        foreach ($item->transcripts as $text) {
            if (!TranscriptFormat::fromMediaType($text->mediaType) instanceof TranscriptFormat) {
                continue;
            }

            try {
                $offered[strtolower(Text::language($text->language ?? $language))][] = $text;
            } catch (InputRefused $refused) {
                $missing[] = $refused->refusal;
            }
        }

        foreach ($offered as $one => $texts) {
            $refusal = $this->episodes->transcript($episode->id, $one) instanceof Transcript ? null : $this->copyTranscript($episode, $one, $texts);

            if ($refusal instanceof Refusal) {
                $missing[] = $refusal;
            }
        }

        return $missing;
    }

    /**
     * The format that keeps the most first; in one format, those whose language is written first, then as in the feed.
     *
     * @param non-empty-list<RemoteText> $texts
     *
     * @return Refusal|null why the last one was not read; null when one was
     */
    private function copyTranscript(Episode $episode, string $language, array $texts): ?Refusal
    {
        $refusal = null;
        usort($texts, static fn (RemoteText $one, RemoteText $other): int => (null === $one->language) <=> (null === $other->language));

        foreach (self::TRANSCRIPTS as $format) {
            foreach (array_filter($texts, static fn (RemoteText $text): bool => TranscriptFormat::fromMediaType($text->mediaType) === $format) as $text) {
                try {
                    $this->texts->saveTranscript($episode->id, $language, $this->files->read($text->address, EpisodeTexts::MAX_TRANSCRIPT_BYTES), $format, $text->captions);

                    return null;
                } catch (InputRefused $refused) {
                    $refusal = $refused->refusal;
                }
            }
        }

        return $refusal;
    }

    /**
     * @return list<Refusal>
     */
    private function copyChapters(Episode $episode, RemoteItem $item): array
    {
        if (!$item->chapters instanceof RemoteText || $this->episodes->chapters($episode->id) instanceof Chapters) {
            return [];
        }

        try {
            $this->texts->saveChapters(
                $episode->id,
                $this->files->read($item->chapters->address, EpisodeTexts::MAX_CHAPTERS_BYTES),
                ChapterFormat::fromMediaType($item->chapters->mediaType) ?? ChapterFormat::Json,
            );

            return [];
        } catch (InputRefused $inputRefused) {
            return [$inputRefused->refusal];
        }
    }

    /**
     * From the title; with the start of the identifier when another episode has it, or when the title makes none.
     */
    private function slug(Podcast $podcast, string $id, RemoteItem $item): string
    {
        $mark = substr($id, 0, 8);

        try {
            $slug = new TransliteratingSlugger(null, Text::MAX_SLUG - \strlen($mark) - 1)->slug($item->details->title)->value;
        } catch (InvalidSlug) {
            return 'episode-'.$mark;
        }

        return $this->episodes->bySlug($podcast->id, $slug) instanceof Episode ? $slug.'-'.$mark : $slug;
    }
}
