<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use DateInterval;
use DateTimeImmutable;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\Event\RestrictionLifted;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\Exception\RestrictionLimitReached;
use Phil\UserBlocks\Exception\SelfRestrictionRefused;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The measures members take against one another, and the one place every feature reads them: forum, messaging,
 * comments, mentions, reactions, follows.
 *
 * A member mutes, ignores or blocks another member; mutes or ignores a group or a domain; saves keyword filters that
 * warn or hide, in the contexts they choose, for good or for a while. The target is never told, and nothing here makes
 * a measure public.
 *
 * Features ask three questions: may this member interact with that one (`canInteract()`), whom among these recipients
 * to notify (`recipientsToNotify()`), and how this member sees each piece of a page (`viewerFilter()`).
 *
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class UserBlocks
{
    /** The most restrictions one member holds, expired ones included until they are purged. */
    public const int MAX_RESTRICTIONS = 10_000;

    /** The most keyword filters one member keeps. */
    public const int MAX_FILTERS = 50;

    /** The most recipients one notification is checked for at once. */
    public const int MAX_RECIPIENTS = 1000;

    public function __construct(
        private UserBlocksStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * The owner stops being notified of the member; the member's content stays in sight.
     */
    public function mute(string $owner, string $member, ?DateTimeImmutable $until = null): Restriction
    {
        return $this->restrict($owner, Target::member($member), RestrictionLevel::Mute, $until);
    }

    /**
     * The owner stops being notified of the member, no longer sees their content, and receives no direct message from
     * them.
     */
    public function ignore(string $owner, string $member, ?DateTimeImmutable $until = null): Restriction
    {
        return $this->restrict($owner, Target::member($member), RestrictionLevel::Ignore, $until);
    }

    /**
     * The owner ignores the member, and every interaction between them is refused, both ways.
     */
    public function block(string $owner, string $member, ?DateTimeImmutable $until = null): Restriction
    {
        return $this->restrict($owner, Target::member($member), RestrictionLevel::Block, $until);
    }

    /**
     * Takes a measure, or changes the one the owner holds on the target. A group or a domain is muted or ignored, never
     * blocked.
     *
     * @param DateTimeImmutable|null $until the moment the measure ends, after now; null for good
     *
     * @throws SelfRestrictionRefused  when the owner aims at themselves
     * @throws RestrictionLimitReached when the owner holds `MAX_RESTRICTIONS` restrictions already
     */
    public function restrict(string $owner, Target $target, RestrictionLevel $level, ?DateTimeImmutable $until = null): Restriction
    {
        $owner = Identifier::member($owner);

        if (TargetKind::Member === $target->kind && $target->value === $owner) {
            throw SelfRestrictionRefused::for($owner);
        }

        if (RestrictionLevel::Block === $level && TargetKind::Member !== $target->kind) {
            throw InvalidUserBlock::because('Only a member is blocked: a group or a domain is muted or ignored.');
        }

        $now = $this->clock->now();

        if ($until instanceof DateTimeImmutable && $until <= $now) {
            throw InvalidUserBlock::because('A measure that ends ends after now.');
        }

        if (!$this->store->find($owner, $target) instanceof Restriction && $this->store->countRestrictionsOf($owner) >= self::MAX_RESTRICTIONS) {
            throw RestrictionLimitReached::restrictions($owner, self::MAX_RESTRICTIONS);
        }

        $restriction = new Restriction($owner, $target, $level, $now, $until);
        $this->store->save($restriction);
        $this->events?->dispatch(new RestrictionAdded($owner, $target->kind, $target->value, $level));

        return $restriction;
    }

    /**
     * Lifts the measure the owner holds on the target, and says whether there was one.
     */
    public function lift(string $owner, Target $target): bool
    {
        $owner = Identifier::member($owner);

        if (!$this->store->find($owner, $target) instanceof Restriction) {
            return false;
        }

        $this->store->remove($owner, $target);
        $this->events?->dispatch(new RestrictionLifted($owner, $target->kind, $target->value));

        return true;
    }

    /**
     * The measure the owner holds on the target now, if any.
     */
    public function restrictionOn(string $owner, Target $target): ?Restriction
    {
        $restriction = $this->store->find(Identifier::member($owner), $target);

        return $restriction instanceof Restriction && $restriction->isActiveAt($this->clock->now()) ? $restriction : null;
    }

    /**
     * The owner's active measures, in the order they were taken, of one kind of target or of all: for their settings
     * page and the export of their data.
     *
     * @return list<Restriction>
     */
    public function restrictionsOf(string $owner, ?TargetKind $kind = null): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->store->restrictionsOf(Identifier::member($owner)),
            static fn (Restriction $restriction): bool => $restriction->isActiveAt($now) && (!$kind instanceof TargetKind || $kind === $restriction->target->kind),
        ));
    }

    /**
     * Saves a keyword filter for the owner.
     *
     * @throws RestrictionLimitReached when the owner keeps `MAX_FILTERS` filters already
     */
    public function addFilter(string $owner, FilterDefinition $definition): KeywordFilter
    {
        $owner = Identifier::member($owner);

        if (\count($this->store->filtersOf($owner)) >= self::MAX_FILTERS) {
            throw RestrictionLimitReached::filters($owner, self::MAX_FILTERS);
        }

        $now = $this->clock->now();
        $filter = new KeywordFilter(new Ulid()->toBase32(), $owner, $definition, $now, $this->endOf($definition, $now));
        $this->store->saveFilter($filter);

        return $filter;
    }

    /**
     * Replaces the definition of one of the owner's filters; a filter that expires counts its life again from now.
     *
     * @throws InvalidUserBlock when the owner has no such filter
     */
    public function updateFilter(string $owner, string $id, FilterDefinition $definition): KeywordFilter
    {
        $owner = Identifier::member($owner);
        $filter = $this->store->findFilter($owner, $id);

        if (!$filter instanceof KeywordFilter) {
            throw InvalidUserBlock::unknownFilter($id);
        }

        $updated = new KeywordFilter($filter->id, $owner, $definition, $filter->since, $this->endOf($definition, $this->clock->now()));
        $this->store->saveFilter($updated);

        return $updated;
    }

    /**
     * Removes one of the owner's filters, and says whether there was one.
     */
    public function removeFilter(string $owner, string $id): bool
    {
        $owner = Identifier::member($owner);

        if (!$this->store->findFilter($owner, $id) instanceof KeywordFilter) {
            return false;
        }

        $this->store->removeFilter($owner, $id);

        return true;
    }

    /**
     * The owner's active keyword filters, in the order they were first saved.
     *
     * @return list<KeywordFilter>
     */
    public function filtersOf(string $owner): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->store->filtersOf(Identifier::member($owner)),
            static fn (KeywordFilter $filter): bool => $filter->isActiveAt($now),
        ));
    }

    /**
     * Whether the actor may do that toward the recipient: a block, by either of them, refuses every interaction; an
     * ignore by the recipient refuses the actor's direct messages. One read of the store. Show a refusal in words that do
     * not say a measure exists.
     */
    public function canInteract(string $actor, string $recipient, Interaction $interaction): bool
    {
        $actor = Identifier::member($actor);
        $recipient = Identifier::member($recipient);

        $now = $this->clock->now();

        return array_all($this->store->between($actor, $recipient), static fn (Restriction $restriction): bool => !$restriction->isActiveAt($now) || !$restriction->level->refuses($interaction, $restriction->owner === $recipient));
    }

    /**
     * The recipients to notify of the content, in the order given: not its author, nor a recipient who mutes, ignores or
     * blocks its author, its group or one of its domains, nor one whose hiding filter of the notifications matches it,
     * nor one the author blocks. Three reads of the store, whatever the number of recipients.
     *
     * @param list<string> $recipients at most `MAX_RECIPIENTS`, each counted once
     *
     * @return list<string>
     */
    public function recipientsToNotify(Content $content, array $recipients): array
    {
        if (\count($recipients) > self::MAX_RECIPIENTS) {
            throw InvalidUserBlock::because(\sprintf('A notification is checked for %d recipients at most at once.', self::MAX_RECIPIENTS));
        }

        $recipients = array_values(array_diff(array_unique(array_map(Identifier::member(...), $recipients)), [$content->author]));

        if ([] === $recipients) {
            return [];
        }

        $restrictions = [];

        foreach ($this->store->restrictionsOn($this->targetsOf($content), $recipients) as $restriction) {
            $restrictions[$restriction->owner][] = $restriction;
        }

        $filters = [];

        foreach ($this->store->filtersFor($recipients) as $filter) {
            $filters[$filter->owner][] = $filter;
        }

        $now = $this->clock->now();
        $blockedByAuthor = $this->blockedBy($content->author, $recipients, $now);
        $notified = [];

        foreach ($recipients as $recipient) {
            if (!isset($blockedByAuthor[$recipient]) && ViewerFilter::compile($recipient, $restrictions[$recipient] ?? [], $filters[$recipient] ?? [], $now)->notifies($content)) {
                $notified[] = $recipient;
            }
        }

        return $notified;
    }

    /**
     * Whether the recipient is notified of the content, as `recipientsToNotify()` decides.
     */
    public function notifies(string $recipient, Content $content): bool
    {
        return [] !== $this->recipientsToNotify($content, [$recipient]);
    }

    /**
     * The viewer's measures and filters, compiled to judge a page of content. Build one per viewer and per request.
     */
    public function viewerFilter(string $viewer): ViewerFilter
    {
        $viewer = Identifier::member($viewer);

        return ViewerFilter::compile($viewer, $this->store->restrictionsOf($viewer), $this->store->filtersOf($viewer), $this->clock->now());
    }

    /**
     * Forgets every measure the member holds, every one held on them, and their keyword filters, when their account is
     * erased.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forget(Identifier::member($member));
    }

    /**
     * Removes the measures and filters that ended, from a scheduled task, and says how many.
     */
    public function purgeExpired(): int
    {
        return $this->store->purgeExpired($this->clock->now());
    }

    /**
     * The targets a recipient may restrict to silence the content: its author, its groups, and each of its domains with
     * every domain above it.
     *
     * @return list<Target>
     */
    private function targetsOf(Content $content): array
    {
        $targets = [Target::member($content->author)];

        foreach ($content->groups as $group) {
            $targets[] = Target::group($group);
        }

        $domains = [];

        foreach ($content->domains as $host) {
            $labels = explode('.', $host);

            foreach (array_keys($labels) as $i) {
                $domain = implode('.', \array_slice($labels, $i));
                $domains[$domain] = Target::domain($domain);
            }
        }

        return [...$targets, ...array_values($domains)];
    }

    /**
     * The recipients the author blocks.
     *
     * @param list<string> $recipients
     *
     * @return array<string, int> the recipients that block, as keys
     */
    private function blockedBy(string $author, array $recipients, DateTimeImmutable $now): array
    {
        $targets = array_map(Target::member(...), $recipients);
        $blocked = [];

        foreach ($this->store->restrictionsOn($targets, [$author]) as $restriction) {
            if (RestrictionLevel::Block === $restriction->level && $restriction->isActiveAt($now)) {
                $blocked[] = $restriction->target->value;
            }
        }

        return array_flip($blocked);
    }

    private function endOf(FilterDefinition $definition, DateTimeImmutable $now): ?DateTimeImmutable
    {
        return null === $definition->expiresIn ? null : $now->add(new DateInterval(\sprintf('PT%dS', $definition->expiresIn)));
    }
}
