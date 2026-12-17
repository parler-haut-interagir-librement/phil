<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application;

use Phil\AuditBundle\Application\Contract\AuditNotifier;
use Phil\AuditBundle\Application\Contract\ImpersonatorResolver;
use Phil\AuditBundle\Application\Contract\TenantScope;
use Phil\AuditBundle\Application\Contract\TransactionScope;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Chain\SiteSegment;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Chain\Transaction;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;
use Phil\AuditBundle\Domain\Contract\CanonicalSerializer;
use Phil\AuditBundle\Domain\Exception\ChainConflict;
use Psr\Clock\ClockInterface;

/**
 * Writes the trail: each event serialized by the application's frozen `CanonicalSerializer` — the non-personal
 * fields and the commitments of the personal ones, never their plaintext —, indexed by its facts, stamped with the
 * current tenant when a `TenantScope` gives one, and chained to the head of its segment. With site segments, the row of
 * a tenant goes to that tenant's own segment ({@see SiteSegment}), so that every site has a chain of its own. A row
 * another process appended first is retried on the new head, a few times. Once recorded, a row is passed to the
 * `AuditNotifier`, when there is one. With a `TransactionScope`, an event's payload carries the unit of work it belongs
 * to under {@see self::TRANSACTION_FIELD}; with an `ImpersonatorResolver`, an event recorded under an account another
 * one switched to carries that other account under {@see self::IMPERSONATOR_FIELD}: both inside the hash like every
 * field.
 */
final readonly class AuditTrail
{
    /**
     * The payload key of the unit of work; a payload that already has one keeps its own.
     */
    public const string TRANSACTION_FIELD = Transaction::FIELD;

    /**
     * The payload key of the account that switched to the acting one; a payload that already has one keeps its own.
     */
    public const string IMPERSONATOR_FIELD = 'impersonator_identifier';

    private const int ATTEMPTS = 3;

    public function __construct(
        private AuditRowRepository $rows,
        private CanonicalSerializer $serializer,
        private ClockInterface $clock,
        private ?TenantScope $tenants = null,
        private ?AuditNotifier $notifier = null,
        private bool $siteSegments = false,
        private ?TransactionScope $transactions = null,
        private ?ImpersonatorResolver $impersonators = null,
    ) {
    }

    /**
     * @param array<string, bool|float|int|string|null> $fields the payload, serialized as is
     * @param Facts|null                                $facts  who did what to which record; without a tenant of its
     *                                                          own, the current one
     */
    public function record(string $segment, array $fields, ?Facts $facts = null): AuditRow
    {
        $facts ??= Facts::none();

        if (null === $facts->tenant) {
            $facts = $facts->inTenant($this->tenants?->current());
        }

        $transaction = $this->transactions?->current();

        if (null !== $transaction) {
            $fields += [self::TRANSACTION_FIELD => $transaction];
        }

        $impersonator = $this->impersonators?->current();

        if (null !== $impersonator) {
            $fields += [self::IMPERSONATOR_FIELD => $impersonator];
        }

        return $this->append($this->segmentFor($segment, $facts->tenant), RowKind::Event, $this->serializer->version(), $this->serializer->serialize($fields), $facts);
    }

    /**
     * Records a read of sensitive data: the facts of {@see Facts::read()}, in the current tenant, and the fields the
     * application keeps about the read — a reason, the screen, the format of an export —, never the data read.
     *
     * @param string                                    $what   what was read, such as `account.profile`
     * @param array<string, bool|float|int|string|null> $fields the payload, serialized as is
     */
    public function recordRead(string $segment, string $what, Subject $subject, ?string $actor = null, array $fields = []): AuditRow
    {
        return $this->record($segment, $fields, Facts::read($what, $subject, $actor));
    }

    /**
     * Records a restore of the database, to anchor at once: the rows after the last anchor may be gone, and this row
     * explains why rather than leaving the gap an alarm. With site segments, a restore of one site is recorded in that
     * site's segment, its tenant named.
     *
     * @param string|null $tenant the site restored; `null` for a segment shared by every site
     */
    public function recordDiscontinuity(string $segment, string $reason, ?string $tenant = null): AuditRow
    {
        return $this->append($this->segmentFor($segment, $tenant), RowKind::Discontinuity, $this->serializer->version(), $this->serializer->serialize(['discontinuity' => $reason]), Facts::none()->inTenant($tenant));
    }

    /**
     * Records a purge in the service segment, before its rows are removed: its payload in the bundle's own encoding
     * ({@see Purge::VERSION}), which verification reads without the application's serializer, and the segment purged
     * as its subject.
     *
     * @param string $serviceSegment the segment purges are recorded in, never purged itself
     */
    public function recordPurge(string $serviceSegment, Purge $purge): AuditRow
    {
        return $this->append($serviceSegment, RowKind::Purge, Purge::VERSION, $purge->payload(), Facts::of(Purge::ACTION, null, Subject::of(Purge::SUBJECT_TYPE, $purge->segment)));
    }

    /**
     * The segment a row of that tenant is recorded in: the site's own with site segments, the one named otherwise.
     */
    public function segmentFor(string $segment, ?string $tenant): string
    {
        return $this->siteSegments && null !== $tenant ? SiteSegment::of($segment, $tenant) : $segment;
    }

    private function append(string $segment, RowKind $kind, string $version, string $payload, Facts $facts): AuditRow
    {
        $row = null;

        for ($attempt = 1; $attempt < self::ATTEMPTS && !$row instanceof AuditRow; ++$attempt) {
            try {
                $row = $this->appendOnHead($segment, $kind, $version, $payload, $facts);
            } catch (ChainConflict) {
                // Another process appended first: read the new head and try again.
            }
        }

        $row ??= $this->appendOnHead($segment, $kind, $version, $payload, $facts);
        $this->notifier?->recorded($row);

        return $row;
    }

    private function appendOnHead(string $segment, RowKind $kind, string $version, string $payload, Facts $facts): AuditRow
    {
        $row = AuditRow::append($this->rows->head($segment), $segment, $kind, $this->clock->now(), $version, $payload, $facts);
        $this->rows->append($row);

        return $row;
    }
}
