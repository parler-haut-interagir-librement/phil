<?php

declare(strict_types=1);

namespace Phil\GuardianConsent\Memory;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\Contract\MinorStore;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The minors in an array, for tests and for a single process. They are lost with the object, or on `reset()`.
 */
final class InMemoryMinorStore implements MinorStore, ResetInterface
{
    /** @var array<string, Minor> */
    private array $minors = [];

    #[Override]
    public function get(MemberId $member): ?Minor
    {
        return $this->minors[$member->value] ?? null;
    }

    #[Override]
    public function save(Minor $minor): void
    {
        $this->minors[$minor->member->value] = $minor;
    }

    #[Override]
    public function remove(MemberId $member): void
    {
        unset($this->minors[$member->value]);
    }

    #[Override]
    public function dueForHandover(CalendarDate $date, int $limit): array
    {
        $due = array_filter(
            $this->minors,
            static fn (Minor $minor): bool => !$minor->handoverNoticedAt instanceof DateTimeImmutable && !$minor->isHandedOver() && !$minor->consentAgeOn->isAfter($date),
        );
        usort($due, static fn (Minor $a, Minor $b): int => [self::instant($a->handoverTriedAt), $a->consentAgeOn->toString(), $a->member->value] <=> [self::instant($b->handoverTriedAt), $b->consentAgeOn->toString(), $b->member->value]);

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function claimHandover(Minor $minor, DateTimeImmutable $at): bool
    {
        $kept = $this->get($minor->member);

        if (!$kept instanceof Minor
            || $kept->handoverNoticedAt instanceof DateTimeImmutable
            || $kept->isHandedOver()
            || !$kept->consentAgeOn->isSameDay($minor->consentAgeOn)
            || self::instant($kept->handoverTriedAt) !== self::instant($minor->handoverTriedAt)) {
            return false;
        }

        $this->save($kept->withHandoverTried($at));

        return true;
    }

    #[Override]
    public function markHandoverNoticed(MemberId $member, DateTimeImmutable $at): void
    {
        $kept = $this->get($member);

        if ($kept instanceof Minor && self::instant($kept->handoverTriedAt) === self::instant($at)) {
            $this->save($kept->withHandoverNoticed($at));
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->minors = [];
    }

    /**
     * Text that sorts and compares as the instant does, before any other when there is none.
     */
    private static function instant(?DateTimeImmutable $at): string
    {
        return $at?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u') ?? '';
    }
}
