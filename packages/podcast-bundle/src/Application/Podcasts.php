<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Creates, finds, changes and removes podcasts. It checks no right: the application does, before it calls.
 */
final readonly class Podcasts
{
    /** The namespace Podcasting 2.0 derives the `podcast:guid` of a feed address in. */
    private const string GUID_NAMESPACE = 'ead4c236-bf58-58c6-a2c6-a6b28d128cb6';

    public function __construct(
        private PodcastRepository $podcasts,
        private Episodes $episodes,
        private PodcastUrls $urls,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Its slug and its `guid`, derived from the address of its feed, never change afterwards.
     *
     * @throws InputRefused when the slug is invalid or taken
     */
    public function create(string $slug, ShowDetails $details): Podcast
    {
        if ($this->podcasts->bySlug(Text::slug($slug)) instanceof Podcast) {
            throw InputRefused::because(Refusal::SlugTaken);
        }

        $podcast = new Podcast(
            Uuid::v7()->toRfc4122(),
            $slug,
            self::guidOf($this->urls->feed($slug)),
            $details,
            $this->clock->now(),
        );
        $this->podcasts->add($podcast);

        return $podcast;
    }

    public function get(string $id): ?Podcast
    {
        return $this->podcasts->get($id);
    }

    public function bySlug(string $slug): ?Podcast
    {
        return $this->podcasts->bySlug($slug);
    }

    /**
     * @param int<1, 500> $limit
     * @param int<0, max> $offset
     *
     * @return list<Podcast> by slug
     */
    public function all(int $limit = 100, int $offset = 0): array
    {
        return $this->podcasts->all($limit, $offset);
    }

    /**
     * @throws NotFound
     */
    public function update(string $id, ShowDetails $details): Podcast
    {
        $now = $this->clock->now();

        return $this->podcasts->change($id, static fn (Podcast $podcast) => $podcast->describe($details, $now));
    }

    /**
     * Sends the listeners of the public feed to its address on another host, once that host has imported it: the feed
     * answers with a permanent redirection. The pages, the audio and the private feeds stay open here.
     *
     * @throws InputRefused when it is not a web address, or is the feed of this very podcast
     * @throws NotFound
     */
    public function moveTo(string $id, string $address): Podcast
    {
        $now = $this->clock->now();
        $address = Text::address($address);

        return $this->podcasts->change($id, function (Podcast $podcast) use ($address, $now): void {
            if (self::withoutScheme($address) === self::withoutScheme($this->urls->feed($podcast->slug))) {
                throw InputRefused::because(Refusal::MovedToItself);
            }

            $podcast->moveTo($address, $now);
        });
    }

    /**
     * Serves the public feed here again. The applications that followed the redirection may keep the other address.
     *
     * @throws NotFound
     */
    public function moveBack(string $id): Podcast
    {
        $now = $this->clock->now();

        return $this->podcasts->change($id, static fn (Podcast $podcast) => $podcast->moveTo(null, $now));
    }

    /**
     * The `podcast:guid` of a podcast whose feed first had this address.
     */
    public static function guidOf(string $feed): string
    {
        return Uuid::v5(Uuid::fromString(self::GUID_NAMESPACE), self::withoutScheme($feed))->toRfc4122();
    }

    /**
     * Removes the podcast, its episodes and their files, and its private feeds. It may be called again after a failure.
     */
    public function remove(string $id): bool
    {
        while ([] !== $episodes = $this->episodes->ofPodcast($id, 100, 0)) {
            foreach ($episodes as $episode) {
                $this->episodes->remove($episode->id);
            }
        }

        return $this->podcasts->remove($id);
    }

    private static function withoutScheme(string $address): string
    {
        return rtrim((string) preg_replace('#^https?://#i', '', $address), '/');
    }
}
