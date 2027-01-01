<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Event\DisplayNameChanged;
use Phil\ProfilesBundle\Domain\Event\ProfileCreated;
use Phil\ProfilesBundle\Domain\Event\ProfileErased;
use Phil\ProfilesBundle\Domain\Event\ProfileUpdated;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Exception\ProfileExists;
use Phil\ProfilesBundle\Domain\Exception\ProfileNotFound;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What a member does to their profile: create it, rename it, choose who sees each part, fill the fields the
 * application declares, appear in the directory or not, erase it. The application checks that the member acting is
 * the profile's member, or a moderator.
 *
 * Holds no state between calls: safe in a worker.
 */
final readonly class Profiles
{
    /** The names the history keeps per member by default. */
    public const int NAME_HISTORY = 20;

    public function __construct(
        private ProfileRepositoryInterface $repository,
        private FieldDefinitions $fields,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private int $nameHistory = self::NAME_HISTORY,
    ) {
        if ($nameHistory < 1 || $nameHistory > Identifier::MAX_PAGE) {
            throw InvalidProfile::because(\sprintf('The history keeps 1 to %d names per member.', Identifier::MAX_PAGE));
        }
    }

    /**
     * The member's profile, created with the name they go by and the audience of its page.
     */
    public function create(string $member, string $displayName, Audience $audience = Audience::Members): Profile
    {
        $member = Identifier::member($member);

        if ($this->repository->find($member) instanceof Profile) {
            throw ProfileExists::of($member);
        }

        $profile = new Profile($member, $displayName, $this->clock->now(), $audience);
        $this->repository->save($profile);
        $this->events?->dispatch(new ProfileCreated($member));

        return $profile;
    }

    /**
     * The name the member goes by changed; the name left goes to the history the moderators read.
     */
    public function rename(string $member, string $displayName): void
    {
        $profile = $this->profile($member);
        $now = $this->clock->now();
        $previous = $profile->rename($displayName, $now);

        if (null === $previous) {
            return;
        }

        $this->repository->save($profile);
        $this->repository->addNameChange(new DisplayNameChange(Ulid::generate($now), $profile->member(), $previous, $now), $this->nameHistory);
        $this->events?->dispatch(new DisplayNameChanged($profile->member()));
        $this->events?->dispatch(new ProfileUpdated($profile->member()));
    }

    /**
     * Who opens the page: everyone, the members only — hidden from visitors —, or the member alone.
     */
    public function changeAudience(string $member, Audience $audience): void
    {
        $profile = $this->profile($member);
        $profile->changeAudience($audience, $this->clock->now());
        $this->saved($profile);
    }

    /**
     * Whether the page appears in the directory.
     */
    public function list(string $member, bool $listed): void
    {
        $profile = $this->profile($member);
        $profile->list($listed, $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The pronouns, in a part of their own, and who sees them: the audience given, or the one they have, the member
     * alone at first. Null or blank removes them.
     */
    public function changePronouns(string $member, ?string $pronouns, ?Audience $audience = null): void
    {
        $profile = $this->profile($member);
        $profile->changePronouns($pronouns, $audience ?? $profile->pronounsAudience(), $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The bio, as plain text, and who sees it: the audience given, or the one it has, the member alone at first. Null or
     * blank removes it.
     */
    public function changeBio(string $member, ?string $bio, ?Audience $audience = null): void
    {
        $profile = $this->profile($member);
        $profile->changeBio($bio, $audience ?? $profile->bioAudience(), $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The links, in the member's order, and who sees them: the audience given, or the one they have, the member alone at
     * first. A link kept keeps its verification.
     *
     * @param list<string> $urls
     */
    public function changeLinks(string $member, array $urls, ?Audience $audience = null): void
    {
        $profile = $this->profile($member);
        $profile->changeLinks($urls, $audience ?? $profile->linksAudience(), $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The value of a field the application declares, and who sees it: the audience given, or the field's present
     * one, or the definition's default. Null or blank erases the value and keeps the audience chosen, so that a value
     * given later is not shown to more people.
     */
    public function changeField(string $member, string $name, ?string $value, ?Audience $audience = null): void
    {
        $profile = $this->profile($member);
        $definition = $this->fields->get($name);
        $field = $this->repository->field($profile->member(), $definition->name);

        if (null === $value || '' === trim($value)) {
            if (!$field instanceof ProfileField) {
                return;
            }

            $kept = $audience ?? $field->audience();

            if ($field->isEmpty() && $kept === $field->audience()) {
                return;
            }

            $field->clear($kept);
            $this->repository->saveField($field);
        } elseif ($field instanceof ProfileField) {
            $field->change($definition, $value, $audience ?? $field->audience());
            $this->repository->saveField($field);
        } else {
            $this->repository->saveField(new ProfileField($profile->member(), $definition, $value, $audience ?? $definition->defaultAudience));
        }

        $profile->touch($this->clock->now());
        $this->saved($profile);
    }

    /**
     * Everything the bundle keeps of the member, for an access request: their profile, whoever may see each part, every
     * field stored, those the application no longer declares included, and the names they left, the latest first.
     *
     * @return array{profile: ?array{display_name: string, audience: string, listed: bool, pronouns: ?string, pronouns_audience: string, bio: ?string, bio_audience: string, links: list<array{url: string, verified_at: ?string}>, links_audience: string, created_at: string, updated_at: string}, fields: list<array{name: string, value: string, audience: string}>, previous_names: list<array{name: string, changed_at: string}>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $profile = $this->repository->find($member);

        return [
            'profile' => $profile instanceof Profile ? [
                'display_name' => $profile->displayName(),
                'audience' => $profile->audience()->value,
                'listed' => $profile->isListed(),
                'pronouns' => $profile->pronouns(),
                'pronouns_audience' => $profile->pronounsAudience()->value,
                'bio' => $profile->bio(),
                'bio_audience' => $profile->bioAudience()->value,
                'links' => array_map(static fn (array $link): array => ['url' => $link['url'], 'verified_at' => $link['verified_at']?->format(\DATE_ATOM)], $profile->links()),
                'links_audience' => $profile->linksAudience()->value,
                'created_at' => $profile->createdAt()->format(\DATE_ATOM),
                'updated_at' => $profile->updatedAt()->format(\DATE_ATOM),
            ] : null,
            'fields' => array_map(static fn (ProfileField $field): array => [
                'name' => $field->name(),
                'value' => $field->value(),
                'audience' => $field->audience()->value,
            ], $this->repository->fields($member)),
            'previous_names' => array_map(static fn (DisplayNameChange $change): array => [
                'name' => $change->previous(),
                'changed_at' => $change->changedAt()->format(\DATE_ATOM),
            ], $this->repository->nameChanges($member, Identifier::MAX_PAGE)),
        ];
    }

    /**
     * Erases the member's profile, its fields and its history of names. Without a profile, what remains of the member is
     * removed all the same, and no event is dispatched.
     */
    public function erase(string $member): void
    {
        $member = Identifier::member($member);

        $known = $this->repository->find($member) instanceof Profile;
        $this->repository->remove($member);

        if ($known) {
            $this->events?->dispatch(new ProfileErased($member));
        }
    }

    private function profile(string $member): Profile
    {
        $member = Identifier::member($member);

        return $this->repository->find($member) ?? throw ProfileNotFound::of($member);
    }

    private function saved(Profile $profile): void
    {
        $this->repository->save($profile);
        $this->events?->dispatch(new ProfileUpdated($profile->member()));
    }
}
