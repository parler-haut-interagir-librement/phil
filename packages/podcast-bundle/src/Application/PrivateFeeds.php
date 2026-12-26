<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\AccessLinks\Exception\InvalidToken;
use Phil\AccessLinks\LinkToken;
use Phil\AccessLinks\TokenHasher;
use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Application\Contract\SubscriberStanding;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Contract\PrivateFeedRepository;
use Phil\PodcastBundle\Domain\Event\PrivateFeedIssued;
use Phil\PodcastBundle\Domain\Event\PrivateFeedRevoked;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Random\Randomizer;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;

/**
 * The private feeds: one address per subscriber and podcast, that a podcast application reads without signing in, and
 * that is revoked alone.
 */
final readonly class PrivateFeeds
{
    public function __construct(
        private PrivateFeedRepository $feeds,
        private PodcastRepository $podcasts,
        private TokenHasher $hasher,
        private PodcastUrls $urls,
        private ClockInterface $clock,
        private ?SubscriberStanding $standing = null,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * Gives a subscriber their feed, in place of the one they had, which stops opening.
     *
     * @param string $subscriber the application's own identifier of the person, such as the one of their account
     *
     * @throws InputRefused when the identifier is not one
     * @throws NotFound
     */
    public function issue(string $podcast, string $subscriber): IssuedFeed
    {
        $show = $this->podcasts->get($podcast) ?? throw NotFound::of('podcast');
        $token = LinkToken::generate(new Randomizer());
        $this->feeds->replace(new PrivateFeed(Uuid::v7()->toRfc4122(), $show->id, $subscriber, $this->hasher->hash($token), $this->clock->now()));
        $this->dispatcher?->dispatch(new PrivateFeedIssued($show->id, $subscriber));

        return new IssuedFeed($show->id, $subscriber, $this->urls->feed($show->slug, $token));
    }

    /**
     * Whether the subscriber has a feed for this podcast.
     */
    public function has(string $podcast, string $subscriber): bool
    {
        return array_any($this->feeds->ofSubscriber($subscriber), static fn (PrivateFeed $feed): bool => $feed->podcast === strtolower($podcast));
    }

    /**
     * Revokes the feed of a subscriber for one podcast.
     *
     * @return bool false when they had none
     */
    public function revoke(string $podcast, string $subscriber): bool
    {
        return 0 < $this->remove($subscriber, strtolower($podcast));
    }

    /**
     * Revokes the feeds of a subscriber, for every podcast.
     *
     * @return int how many were revoked
     */
    public function revokeAll(string $subscriber): int
    {
        return $this->remove($subscriber);
    }

    /**
     * Whether the token opens the private feed of this podcast, its holder still a subscriber.
     */
    public function opens(Podcast $podcast, #[SensitiveParameter] string $token): bool
    {
        try {
            $hashes = $this->hasher->candidates(LinkToken::parse($token));
        } catch (InvalidToken) {
            return false;
        }

        $feed = $this->feeds->byToken($hashes);

        return $feed instanceof PrivateFeed && $feed->podcast === $podcast->id && ($this->standing?->isActive($podcast, $feed->subscriber) ?? true);
    }

    private function remove(string $subscriber, ?string $podcast = null): int
    {
        $revoked = 0;

        foreach ($this->feeds->ofSubscriber($subscriber) as $feed) {
            if ((null === $podcast || $podcast === $feed->podcast) && $this->feeds->remove($feed->id)) {
                ++$revoked;
                $this->dispatcher?->dispatch(new PrivateFeedRevoked($feed->podcast, $feed->subscriber));
            }
        }

        return $revoked;
    }
}
