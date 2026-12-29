<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Contract\PlanOperation;
use Phil\ContentExpiry\Event\ExpiryPlanned;
use Phil\ContentExpiry\Exception\AccessDenied;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Records;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Sets the two dates of a content in one language — the end of its embargo and its expiry —, and plans what happens
 * then.
 */
final readonly class ExpiryPlanner
{
    private const int HORIZON_DAYS = 36500;

    private Records $records;

    private Announcer $announcer;

    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpirySchedule $schedule,
        private ExpiryAccess $access,
        private ExpiryRules $rules,
        private ExpiryActions $actions,
        private ClockInterface $clock,
        EventDispatcherInterface $events,
        ?LoggerInterface $logger = null,
    ) {
        $this->records = new Records($store, $rules);
        $this->announcer = new Announcer($events, $logger);
    }

    /**
     * Follows a content that is online under the rule of its kind: dates its first verification and, when the kind has a
     * life and the content no expiry of its own, its expiry. A content already followed is left as it is, but for a
     * verification left out while it was offline, dated again, and for a record closed before it came back, open again.
     * An embargo that ended with this publication is done. One that is offline waits for its publication.
     *
     * @throws ContentGone
     * @throws InvalidExpiry  when the application does not offer the action of the rule
     * @throws ActionRefused  when the schedule refuses it
     * @throws ContentChanged when another request follows it at the same time
     */
    public function track(Publication $publication): ExpiryRecord
    {
        $isBack = true === $this->store->find($publication)?->isClosed();
        $now = $this->clock->now();
        $kept = $this->records->open($publication, $now);
        $isFollowed = $kept->trackedAt instanceof DateTimeImmutable;
        $isPublicationDue = $kept->isPublicationDue(Instant::of($now));
        $record = $this->records->followed($kept, $now);

        if (!$isBack && $isFollowed && ($kept->expiredAt instanceof DateTimeImmutable || $kept->nextReviewAt instanceof DateTimeImmutable || !$record->nextReviewAt instanceof DateTimeImmutable)) {
            // Nothing else to follow, but an embargo that is over.
            return $isPublicationDue && $this->facts($publication)->isOnline() ? $this->store->save($kept->embargoedUntil(null)) : $kept;
        }

        if (!$this->facts($publication)->isOnline()) {
            return $kept;
        }

        $record = $isPublicationDue ? $record->embargoedUntil(null) : $record;

        $rule = $this->rules->for($publication->reference->resourceKey);

        if ($isFollowed || null === $rule->expiresAfterDays || $record->expiresAt instanceof DateTimeImmutable) {
            return $this->store->save($record);
        }

        $this->actions->get($rule->action);
        $expiresAt = Instant::plusDays($now, $rule->expiresAfterDays);

        return $this->store->atomically(function () use ($record, $rule, $expiresAt): ExpiryRecord {
            $saved = $this->store->save($record->expiring($expiresAt, $rule->action, $rule->target));
            $this->schedule->plan($record->publication, ExpirySchedule::EXPIRE, $expiresAt);

            return $saved;
        });
    }

    /**
     * Keeps a content from the public until a date, when it is published.
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws InvalidExpiry  when the content is already online or has no draft in this language, or the date is past or
     *                        after its expiry
     * @throws ActionRefused  when the schedule refuses it
     * @throws ContentChanged when another request changed the record
     */
    public function embargo(string $actor, Publication $publication, DateTimeInterface $until): ExpiryRecord
    {
        $this->assertAllowed($actor, $publication, PlanOperation::Embargo);
        $facts = $this->facts($publication);
        $record = $this->records->open($publication, $this->clock->now());

        if ($facts->isOnline()) {
            throw InvalidExpiry::because('A content already online cannot be put under embargo: take it offline first.');
        }

        $this->assertWritten($facts);

        $until = $this->future($until);

        if ($record->expiresAt instanceof DateTimeImmutable && $until >= $record->expiresAt) {
            throw InvalidExpiry::because('An embargo ends before the content expires.');
        }

        return $this->write($actor, $record->embargoedUntil($until), fn () => $this->schedule->plan($publication, ExpirySchedule::PUBLISH, $until));
    }

    /**
     * Removes an embargo, over or not, and the publication planned at its end. The content is not published.
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws ContentChanged
     */
    public function liftEmbargo(string $actor, Publication $publication): ExpiryRecord
    {
        $this->assertAllowed($actor, $publication, PlanOperation::LiftEmbargo);
        $this->facts($publication);
        $record = $this->records->open($publication, $this->clock->now());

        if (!$record->visibleFrom instanceof DateTimeImmutable) {
            return $record;
        }

        return $this->write($actor, $record->embargoedUntil(null), fn () => $this->schedule->cancel($publication, ExpirySchedule::PUBLISH));
    }

    /**
     * Makes a content expire at a date, with an action of its own or the one of its kind. To replace another action, or its
     * target, the person must be allowed to give it up too.
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws InvalidExpiry  when the content is not written in this language, the date is past or before the end of the
     *                        embargo, or the action is not offered
     * @throws ActionRefused  when the schedule refuses it
     * @throws ContentChanged when another request changed the record
     */
    public function expireAt(string $actor, Publication $publication, DateTimeInterface $at, ?string $action = null, ?string $target = null): ExpiryRecord
    {
        $rule = $this->rules->for($publication->reference->resourceKey);
        $target = Text::target($target) ?? (null === $action || $action === $rule->action ? $rule->target : null);
        $action = $this->actions->get($action ?? $rule->action)->name();
        $this->assertAllowed($actor, $publication, PlanOperation::Expire, $action, $target);
        $facts = $this->facts($publication);
        $record = $this->records->open($publication, $this->clock->now());

        if ($record->expiresAt instanceof DateTimeImmutable && [$record->action, $record->target] !== [$action, $target]) {
            $this->assertAllowed($actor, $publication, PlanOperation::Keep, $record->action, $record->target);
        }

        $this->assertWritten($facts);
        $at = $this->future($at);

        if ($record->visibleFrom instanceof DateTimeImmutable && $at <= $record->visibleFrom) {
            throw InvalidExpiry::because('A content expires after the end of its embargo.');
        }

        return $this->write($actor, $this->followed($record, $facts)->expiring($at, $action, $target), fn () => $this->schedule->plan($publication, ExpirySchedule::EXPIRE, $at));
    }

    /**
     * Removes the expiry date, reached or not, or the mention of the one a content lost in the trash. A content its action
     * took offline stays offline until it is published.
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws ContentChanged
     */
    public function keep(string $actor, Publication $publication): ExpiryRecord
    {
        $record = $this->records->open($publication, $this->clock->now());
        $this->assertAllowed($actor, $publication, PlanOperation::Keep, $record->action, $record->target);
        $facts = $this->facts($publication);

        if (!$record->expiresAt instanceof DateTimeImmutable && !$record->removedExpiresAt instanceof DateTimeImmutable) {
            return $record;
        }

        return $this->write($actor, $this->followed($record, $facts)->expiring(null, null, null), fn () => $this->schedule->cancel($publication, ExpirySchedule::EXPIRE));
    }

    private function assertAllowed(string $actor, Publication $publication, PlanOperation $operation, ?string $action = null, ?string $target = null): void
    {
        if (!$this->access->mayPlan(Text::actor($actor), $publication, $operation, $action, $target)) {
            throw AccessDenied::to($operation->value, Text::name($publication));
        }
    }

    /**
     * A content that is offline is followed from its publication.
     */
    private function followed(ExpiryRecord $record, ContentFacts $facts): ExpiryRecord
    {
        return $facts->isOnline() ? $this->records->followed($record, $this->clock->now()) : $record;
    }

    private function assertWritten(ContentFacts $facts): void
    {
        if (!$facts->isOnline() && !$facts->hasDraft) {
            throw InvalidExpiry::because('The content is not written in this language.');
        }
    }

    private function facts(Publication $publication): ContentFacts
    {
        return $this->inspector->inspect($publication) ?? throw ContentGone::named(Text::name($publication));
    }

    private function future(DateTimeInterface $at): DateTimeImmutable
    {
        $at = Instant::of($at);
        $now = $this->clock->now();

        return $at > $now && $at <= Instant::plusDays($now, self::HORIZON_DAYS)
            ? $at
            : throw InvalidExpiry::because('A date is in the future, within a hundred years.');
    }

    /**
     * @param callable(): void $plan
     */
    private function write(string $actor, ExpiryRecord $record, callable $plan): ExpiryRecord
    {
        $saved = $this->store->atomically(function () use ($record, $plan): ExpiryRecord {
            $saved = $this->store->save($record);
            $plan();

            return $saved;
        });
        $this->announcer->announce(new ExpiryPlanned($saved->publication, $actor, $saved->visibleFrom, $saved->expiresAt, $saved->action));

        return $saved;
    }
}
