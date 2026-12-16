<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Internal\Name;

/**
 * A feature a member of a platform holds from one moment until another, or with no end while the platform keeps
 * renewing it. The window is half-open: the entitlement no longer holds at its end.
 */
final readonly class Entitlement
{
    private function __construct(
        public string $source,
        public string $memberId,
        public string $feature,
        public DateTimeImmutable $start,
        public ?DateTimeImmutable $end,
    ) {
    }

    /**
     * @throws InvalidEntitlement when a name breaks its rule or the end comes before the start
     */
    public static function of(string $source, string $memberId, string $feature, DateTimeImmutable $start, ?DateTimeImmutable $end = null): self
    {
        $utc = new DateTimeZone('UTC');
        $start = $start->setTimezone($utc);
        $end = $end?->setTimezone($utc);

        if ($end instanceof DateTimeImmutable && $end < $start) {
            throw InvalidEntitlement::because('the end comes before the start');
        }

        return new self(
            Name::key($source, 'source'),
            Name::id($memberId, 'member id'),
            Name::key($feature, 'feature'),
            $start,
            $end,
        );
    }

    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        return $this->start <= $moment && (!$this->end instanceof DateTimeImmutable || $moment < $this->end);
    }

    /**
     * The same entitlement, ending at `$end` instead; null removes the end.
     *
     * @throws InvalidEntitlement when the end comes before the start
     */
    public function endingAt(?DateTimeImmutable $end): self
    {
        return self::of($this->source, $this->memberId, $this->feature, $this->start, $end);
    }
}
