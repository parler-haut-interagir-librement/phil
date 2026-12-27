<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Profiles;

use Override;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\ProfileView;
use Phil\ProfilesBundle\Application\ShownLink;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\Url\Url;

/**
 * The profile a member has in `phil/profiles-bundle`, as a visitor who is not signed in reads it: what the member keeps
 * for other members, or from everyone, never reaches a programme.
 */
final readonly class PublicProfiles implements MemberProfiles
{
    /**
     * @param string $accountKind the kind of the references of the accounts that have a profile
     */
    public function __construct(
        private ProfilePages $pages,
        private string $accountKind = 'user',
    ) {
    }

    #[Override]
    public function publicProfile(ResourceReference $account): ?SpeakerProfile
    {
        if ($account->key !== $this->accountKind) {
            return null;
        }

        try {
            $view = $this->pages->view($account->id, Viewer::visitor());

            return $view instanceof ProfileView ? new SpeakerProfile($view->displayName, $view->pronouns, biography: $view->bio, links: $this->links($view)) : null;
        } catch (InvalidProfile|InputRefused) {
            // No identifier of a member, or a name that shows as nothing.
            return null;
        }
    }

    /**
     * The links, each named by its host.
     *
     * @return list<ProfileLink>
     */
    private function links(ProfileView $view): array
    {
        return array_map(
            static fn (ShownLink $link): ProfileLink => new ProfileLink(mb_substr(Url::fromString($link->url)->host, 0, ProfileLink::MAX_LABEL), $link->url),
            $view->links,
        );
    }
}
