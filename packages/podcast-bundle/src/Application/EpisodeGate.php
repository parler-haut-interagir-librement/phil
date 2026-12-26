<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\ChapterList;
use Phil\TimedText\Track;
use Phil\TimedText\TranscriptFormat;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * The one way in for a listener: which episodes they may open, and what goes with each. A draft, an episode to come and
 * one for the subscribers are the same as none for who may not hear them, down to their chapters and transcripts.
 */
final readonly class EpisodeGate
{
    public function __construct(
        private PodcastRepository $podcasts,
        private EpisodeRepository $episodes,
        private ClockInterface $clock,
        private ?SubscriberAccess $access = null,
        private ?PrivateFeeds $feeds = null,
    ) {
    }

    public function podcast(string $slug): ?Podcast
    {
        return $this->podcasts->bySlug($slug);
    }

    /**
     * The podcast whose private feed this token opens.
     */
    public function podcastOf(string $slug, #[SensitiveParameter] string $token): ?Podcast
    {
        $podcast = $this->podcasts->bySlug($slug);

        return $podcast instanceof Podcast && true === $this->feeds?->opens($podcast, $token) ? $podcast : null;
    }

    public function isSubscriber(Podcast $podcast): bool
    {
        return $this->access?->isSubscriber($podcast) ?? false;
    }

    /**
     * The episode, for a visitor, or for the holder of a private feed when its token is given.
     */
    public function open(string $podcast, string $episode, #[SensitiveParameter] ?string $token = null): ?OpenEpisode
    {
        $show = null === $token ? $this->podcast($podcast) : $this->podcastOf($podcast, $token);

        if (!$show instanceof Podcast) {
            return null;
        }

        $found = $this->episodes->bySlug($show->id, $episode);
        $out = $found instanceof Episode && $found->isOut($this->clock->now()) ? $found : null;

        // Asked of an episode that does not exist too: the session a voter reads shows in the headers of the answer, and
        // would tell a reserved episode from none.
        if (null === $token && Audience::Everyone !== $out?->audience() && !$this->isSubscriber($show)) {
            return null;
        }

        return $out instanceof Episode ? new OpenEpisode($show, $out, $token) : null;
    }

    /**
     * The episodes that are out, the newest first, or the oldest.
     *
     * @return list<Episode>
     */
    public function episodes(Podcast $podcast, bool $withSubscribers, int $limit, int $offset = 0, bool $oldestFirst = false): array
    {
        return $this->episodes->out($podcast->id, $this->clock->now(), $withSubscribers, $limit, $offset, $oldestFirst);
    }

    public function count(Podcast $podcast, bool $withSubscribers): int
    {
        return $this->episodes->countOut($podcast->id, $this->clock->now(), $withSubscribers);
    }

    public function chapters(OpenEpisode $open): ?ChapterList
    {
        $chapters = $this->episodes->chapters($open->episode->id);

        return $chapters instanceof Chapters ? ChapterFormat::Json->reader()->read($chapters->json()) : null;
    }

    public function transcript(OpenEpisode $open, string $language): ?Track
    {
        $transcript = $this->episodes->transcript($open->episode->id, strtolower($language));

        return $transcript instanceof Transcript ? TranscriptFormat::WebVtt->reader()->read($transcript->webVtt()) : null;
    }

    /**
     * @return list<string> the languages of its transcripts
     */
    public function transcriptLanguages(OpenEpisode $open): array
    {
        return $this->episodes->transcriptLanguages([$open->episode->id])[$open->episode->id] ?? [];
    }
}
