<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Event\ProfileUpdated;
use Phil\ProfilesBundle\Domain\Exception\ProfileNotFound;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Verifies a profile's links as Mastodon does: a link is verified when its page links back to the profile's page by a
 * `rel="me"` link. Each page is fetched, so the verification belongs in a message handler, never in a request.
 *
 * The profile is read again after the fetches: a link the member removed meanwhile is not brought back, and a link
 * whose page no longer links back loses its mark.
 */
final readonly class LinkVerifier
{
    public function __construct(
        private ProfileRepositoryInterface $repository,
        private LinkCheckerInterface $checker,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Verifies the member's links against the address of their profile page; the links verified, canonical.
     *
     * @return list<string>
     */
    public function verify(string $member, Url $profileUrl): array
    {
        $member = Identifier::member($member);
        $profile = $this->repository->find($member) ?? throw ProfileNotFound::of($member);
        $verified = [];

        foreach ($profile->links() as $link) {
            $page = Url::fromString($link['url']);

            if ($this->checker->linksBack($page, $profileUrl)) {
                $verified[] = $page->toString();
            }
        }

        $profile = $this->current($member);

        if (!$profile instanceof Profile) {
            return [];
        }

        $profile->markVerified($verified, $this->clock->now());
        $this->repository->save($profile);
        $this->events?->dispatch(new ProfileUpdated($member));

        return array_values(array_intersect($verified, array_column($profile->links(), 'url')));
    }

    /**
     * The profile as it is now, read again after the fetches: it may have changed, or be gone.
     *
     * @phpstan-impure
     */
    private function current(string $member): ?Profile
    {
        return $this->repository->find($member);
    }
}
