<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use DateTimeImmutable;
use Phil\PodcastBundle\Application\Contract\AudioStorage;
use Phil\PodcastBundle\Domain\Contract\DownloadLog;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Event\EpisodePublished;
use Phil\PodcastBundle\Domain\Event\EpisodeRemoved;
use Phil\PodcastBundle\Domain\Event\EpisodeUnpublished;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Creates, finds, changes, publishes and removes episodes, drafts included. It checks no right: the application does,
 * before it calls. What a listener may open goes through {@see EpisodeGate}.
 */
final readonly class Episodes
{
    public function __construct(
        private EpisodeRepository $episodes,
        private PodcastRepository $podcasts,
        private AudioStorage $storage,
        private DownloadLog $downloads,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * Adds a draft.
     *
     * @throws InputRefused when the slug is invalid or taken in this podcast
     * @throws NotFound     when the podcast does not exist
     */
    public function add(string $podcast, string $slug, EpisodeDetails $details): Episode
    {
        $show = $this->podcasts->get($podcast);

        if (!$show instanceof Podcast) {
            throw NotFound::of('podcast');
        }

        if ($this->episodes->bySlug($show->id, Text::slug($slug)) instanceof Episode) {
            throw InputRefused::because(Refusal::SlugTaken);
        }

        $episode = new Episode(Uuid::v7()->toRfc4122(), $show->id, $slug, $details, $this->clock->now());
        $this->episodes->add($episode);

        return $episode;
    }

    public function get(string $id): ?Episode
    {
        return $this->episodes->get($id);
    }

    /**
     * @param int<1, 500> $limit
     * @param int<0, max> $offset
     *
     * @return list<Episode> the drafts first, then the newest
     */
    public function ofPodcast(string $podcast, int $limit = 100, int $offset = 0): array
    {
        return $this->episodes->ofPodcast($podcast, $limit, $offset);
    }

    /**
     * @throws InputRefused when it goes to the subscribers while its audio is elsewhere
     * @throws NotFound
     */
    public function update(string $id, EpisodeDetails $details): Episode
    {
        $now = $this->clock->now();

        return $this->episodes->change($id, static fn (Episode $episode) => $episode->describe($details, $now));
    }

    /**
     * The number to propose to the author when the episode is about to be published for the first time: the one it has,
     * else the next of its season. Nothing is written: the author confirms it or changes it, and it goes to `publish()`.
     *
     * @return int|null null for a trailer or a bonus, and for an episode without a number that has already been out
     *
     * @throws NotFound
     */
    public function proposedNumber(string $id): ?int
    {
        $episode = $this->episodes->get($id) ?? throw NotFound::of('episode');
        $details = $episode->details();

        if (null !== $details->number || EpisodeType::Full !== $details->type || $episode->wasOut($this->clock->now())) {
            return $details->number;
        }

        $next = ($this->episodes->lastNumber($episode->podcast, $details->season) ?? 0) + 1;

        return $next <= EpisodeDetails::MAX_NUMBER ? $next : null;
    }

    /**
     * Publishes the episode now, or at the date given: past, it takes its place among the older ones; to come, the
     * episode is out by itself when the date comes.
     *
     * @param int|null $number its number, such as the one of `proposedNumber()`; the one it has when null
     *
     * @throws InputRefused when it has no audio, or when the number is out of bounds
     * @throws NotFound
     */
    public function publish(string $id, ?DateTimeImmutable $at = null, ?int $number = null): Episode
    {
        $now = $this->clock->now();
        $at ??= $now;
        $episode = $this->episodes->change($id, static fn (Episode $episode) => $episode->publish($at, $now, $number));
        $this->dispatcher?->dispatch(new EpisodePublished($episode->podcast, $episode->id, $episode->publishedAt() ?? $at));

        return $episode;
    }

    /**
     * Makes the episode a draft again: its page and its files answer 404. The applications that downloaded it keep it.
     *
     * @throws NotFound
     */
    public function unpublish(string $id): Episode
    {
        $now = $this->clock->now();
        $episode = $this->episodes->change($id, static fn (Episode $episode) => $episode->unpublish($now));
        $this->dispatcher?->dispatch(new EpisodeUnpublished($episode->podcast, $episode->id));

        return $episode;
    }

    public function remove(string $id): bool
    {
        $episode = $this->episodes->get($id);

        if (!$episode instanceof Episode || !$this->episodes->remove($episode->id)) {
            return false;
        }

        $key = $episode->audio()?->key;

        if (null !== $key) {
            $this->storage->delete($key);
        }

        $this->downloads->forget($episode->id);
        $this->dispatcher?->dispatch(new EpisodeRemoved($episode->podcast, $episode->id));

        return true;
    }
}
