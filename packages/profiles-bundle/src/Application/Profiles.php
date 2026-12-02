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
     * The pronouns, in a part of their own, and who sees them; null or blank removes them.
     */
    public function changePronouns(string $member, ?string $pronouns, Audience $audience = Audience::Members): void
    {
        $profile = $this->profile($member);
        $profile->changePronouns($pronouns, $audience, $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The bio, as plain text, and who sees it; null or blank removes it.
     */
    public function changeBio(string $member, ?string $bio, Audience $audience = Audience::Members): void
    {
        $profile = $this->profile($member);
        $profile->changeBio($bio, $audience, $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The links, in the member's order, and who sees them. A link kept keeps its verification.
     *
     * @param list<string> $urls
     */
    public function changeLinks(string $member, array $urls, Audience $audience = Audience::Members): void
    {
        $profile = $this->profile($member);
        $profile->changeLinks($urls, $audience, $this->clock->now());
        $this->saved($profile);
    }

    /**
     * The value of a field the application declares, and who sees it: the audience given, or the field's present
     * one, or the definition's default. Null or blank removes the value.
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

            $this->repository->removeField($field);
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
     * Erases the member's profile, its fields and its history of names; nothing when there is none.
     */
    public function erase(string $member): void
    {
        $member = Identifier::member($member);

        if (!$this->repository->find($member) instanceof Profile) {
            return;
        }

        $this->repository->remove($member);
        $this->events?->dispatch(new ProfileErased($member));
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
