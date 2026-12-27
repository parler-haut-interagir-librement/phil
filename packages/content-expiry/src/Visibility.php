<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\State\Audience;
use Phil\ContentExpiry\State\VisibilityMoment;
use Psr\Clock\ClockInterface;

/**
 * Whether the dates of a content let it be read. They hold at the very second, even when the schedule runs late; whether
 * the content is online stays the matter of phil/content-bundle.
 */
final readonly class Visibility
{
    public function __construct(
        private ExpiryStore $store,
        private ExpiryActions $actions,
        private ClockInterface $clock,
    ) {
    }

    public function isVisible(Publication $publication, Audience $audience = Audience::Public, ?DateTimeInterface $at = null): bool
    {
        if (Audience::Drafts === $audience) {
            return true;
        }

        $record = $this->store->find($publication);

        return !$record instanceof ExpiryRecord || $this->allows($record, Instant::of($at ?? $this->clock->now()));
    }

    /**
     * What the public sees one second before each date, and at the date.
     *
     * @return list<VisibilityMoment>
     */
    public function preview(Publication $publication): array
    {
        $record = $this->store->find($publication);
        $moments = [];

        foreach (['embargo' => $record?->visibleFrom, 'expiry' => $record?->expiresAt] as $bound => $at) {
            if ($record instanceof ExpiryRecord && $at instanceof DateTimeImmutable) {
                $before = Instant::of($at)->sub(new DateInterval('PT1S'));
                $moments[] = new VisibilityMoment($bound.'_before', $before, $this->allows($record, $before));
                $moments[] = new VisibilityMoment($bound.'_after', $at, $this->allows($record, $at));
            }
        }

        return $moments;
    }

    private function allows(ExpiryRecord $record, DateTimeImmutable $at): bool
    {
        if ($record->visibleFrom instanceof DateTimeImmutable && $at < $record->visibleFrom) {
            return false;
        }

        return !$record->expiresAt instanceof DateTimeImmutable
            || $at < $record->expiresAt
            || null === $record->action
            || !$this->actions->hides($record->action);
    }
}
