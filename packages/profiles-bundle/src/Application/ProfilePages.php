<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Exception\ActionNotAllowed;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\Url\Url;

/**
 * What a viewer reads of the profiles: a page, the directory, the structured data of a public page, and, for a
 * moderator, the names a member went by. Nothing is shown beyond the audience the member chose.
 *
 * Holds no state between calls: safe in a worker.
 */
final readonly class ProfilePages
{
    /** The most filters one search of the directory combines. */
    public const int MAX_FILTERS = 5;

    public function __construct(
        private ProfileRepositoryInterface $repository,
        private FieldDefinitions $fields,
        private ProfileAccessInterface $access,
    ) {
    }

    /**
     * The member's profile as the viewer sees it, or null when there is none for them: no profile, a page whose
     * audience does not admit them, or a member who keeps it from them.
     */
    public function view(string $owner, Viewer $viewer): ?ProfileView
    {
        $profile = $this->repository->find(Identifier::member($owner));

        if (!$profile instanceof Profile || !$this->opens($profile, $viewer)) {
            return null;
        }

        $owner = $profile->member();
        $links = [];
        $fields = [];

        if ($profile->linksAudience()->admits($viewer, $owner)) {
            foreach ($profile->links() as $link) {
                $links[] = new ShownLink($link['url'], $link['verified_at']);
            }
        }

        $values = [];

        foreach ($this->repository->fields($owner) as $field) {
            $values[$field->name()] = $field;
        }

        foreach ($this->fields->all() as $name => $definition) {
            $field = $values[$name] ?? null;

            if (null !== $field && !$field->isEmpty() && $field->audience()->admits($viewer, $owner)) {
                $fields[$name] = new ShownField($name, $definition->type, $field->value(), $field->audience());
            }
        }

        return new ProfileView(
            $owner,
            $profile->displayName(),
            $profile->pronounsAudience()->admits($viewer, $owner) ? $profile->pronouns() : null,
            $profile->bioAudience()->admits($viewer, $owner) ? $profile->bio() : null,
            $links,
            $fields,
            $viewer->is($owner),
        );
    }

    /**
     * The listed profiles the viewer may open, by name, filtered on the filterable fields whose value the viewer sees.
     * A profile its member keeps from the viewer is left out of the page, which may then hold fewer rows than asked.
     *
     * @param array<array-key, string> $filters the field names and the values to find, compared without case
     *
     * @return list<DirectoryEntry>
     */
    public function directory(Viewer $viewer, array $filters = [], int $limit = 20, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        if (\count($filters) > self::MAX_FILTERS) {
            throw InvalidProfile::because(\sprintf('A search of the directory combines %d filters at most.', self::MAX_FILTERS));
        }

        $keys = [];

        foreach ($filters as $name => $value) {
            $definition = $this->fields->get((string) $name);

            if (!$definition->filterable) {
                throw InvalidProfile::because(\sprintf('The directory does not filter on the field "%s".', $definition->name));
            }

            $keys[$definition->name] = Identifier::key($definition->normalize($value));
        }

        $entries = [];

        foreach ($this->repository->directory(Audience::seenBy($viewer), $keys, $limit, $offset) as $profile) {
            $owner = $profile->member();

            if (!$viewer->moderator && !$viewer->is($owner) && $this->access->hides($owner, $viewer)) {
                continue;
            }

            $entries[] = new DirectoryEntry($owner, $profile->displayName(), $profile->pronounsAudience()->admits($viewer, $owner) ? $profile->pronouns() : null);
        }

        return $entries;
    }

    /**
     * The schema.org `Person` of a public profile, for a JSON-LD script of its page: the name, the address of the page,
     * the public bio and the public links found to link back. Null when a visitor would not open the page.
     *
     * @return array<string, mixed>|null
     */
    public function personJsonLd(string $owner, Url $pageUrl): ?array
    {
        $view = $this->view($owner, Viewer::visitor());

        if (!$view instanceof ProfileView) {
            return null;
        }

        $person = ['@context' => 'https://schema.org', '@type' => 'Person', 'name' => $view->displayName, 'url' => $pageUrl->toString()];

        if (null !== $view->bio) {
            $person['description'] = $view->bio;
        }

        $sameAs = array_values(array_map(
            static fn (ShownLink $link): string => $link->url,
            array_filter($view->links, static fn (ShownLink $link): bool => $link->isVerified()),
        ));

        if ([] !== $sameAs) {
            $person['sameAs'] = $sameAs;
        }

        return $person;
    }

    /**
     * The names the member went by, the latest first, for a moderator only.
     *
     * @return list<DisplayNameChange>
     */
    public function nameHistory(string $member, Viewer $viewer, int $limit = 20): array
    {
        if (!$viewer->moderator) {
            throw ActionNotAllowed::because('Only a moderator reads the names a member went by.');
        }

        Identifier::page($limit, 0);

        return $this->repository->nameChanges(Identifier::member($member), $limit);
    }

    private function opens(Profile $profile, Viewer $viewer): bool
    {
        $owner = $profile->member();

        if ($viewer->moderator || $viewer->is($owner)) {
            return true;
        }

        return $profile->audience()->admits($viewer, $owner) && !$this->access->hides($owner, $viewer);
    }
}
