<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application;

use Phil\AuditBundle\Domain\Chain\ChainBreak;
use Phil\AuditBundle\Domain\Chain\ChainVerifier;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Chain\SiteSegment;
use Phil\AuditBundle\Domain\Contract\AnchorReader;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;

/**
 * Verifies the trail, segment by segment, against its anchors when they can be read back, and against the purges the
 * service segment records ({@see Purging}): only an intact purge row is read, so that a row changed to retire anchors
 * retires none.
 */
final readonly class TrailVerification
{
    public function __construct(
        private AuditRowRepository $rows,
        private ?AnchorReader $anchors = null,
        private ?string $serviceSegment = null,
    ) {
    }

    /**
     * @param list<string>|null $segments every segment when `null`
     * @param string|null       $tenant   only the segments of that site ({@see SiteSegment}) among them
     *
     * @return array<string, list<ChainBreak>> the breaks of each segment verified, alarms and explained ones; the
     *                                         segment holds when none is an alarm
     */
    public function verify(?array $segments = null, ?string $tenant = null): array
    {
        $verifier = new ChainVerifier();
        $breaks = [];
        $purges = $this->purges();

        foreach ($segments ?? $this->rows->segments() as $segment) {
            if (null !== $tenant && !SiteSegment::belongsTo($segment, $tenant)) {
                continue;
            }

            $breaks[$segment] = $verifier->verify($segment, $this->rows->rows($segment), $this->anchors?->anchors($segment) ?? [], $purges[$segment] ?? []);
        }

        return $breaks;
    }

    /**
     * @return array<string, list<Purge>> the purges the service segment records, by segment purged, oldest first
     */
    public function purges(): array
    {
        $purges = [];

        foreach (null === $this->serviceSegment ? [] : $this->rows->rows($this->serviceSegment) as $row) {
            $purge = $row->isIntact() ? Purge::fromRow($row) : null;

            if ($purge instanceof Purge) {
                $purges[$purge->segment][] = $purge;
            }
        }

        return $purges;
    }
}
