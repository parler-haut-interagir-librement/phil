<?php

declare(strict_types=1);

namespace Phil\Checkin\Tests\Unit\Offline;

use Phil\Checkin\AdmissionPolicy;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialStatus;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\InMemoryCheckInLedger;
use Phil\Checkin\Offline\ManifestEntry;
use Phil\Checkin\Offline\ManifestIssuer;
use Phil\Checkin\Offline\OfflineScan;
use Phil\Checkin\Offline\OfflineSync;
use Phil\Checkin\Offline\SyncStatus;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;
use Phil\Checkin\Tests\Unit\Fixture\FixedCredentials;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * A ticket revoked, the network cut, the scan refused (CVE-2026-127138 of pretix: a revocation bypassed offline).
 */
#[CoversClass(ManifestIssuer::class)]
#[CoversClass(ManifestEntry::class)]
#[CoversClass(OfflineSync::class)]
final class RevokedOfflineTest extends TestCase
{
    private MockClock $clock;

    private CheckpointId $hall;

    private DeviceId $device;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-08T10:00:00+00:00');
        $this->hall = CheckpointId::of('hall');
        $this->device = DeviceId::of('door-1');
    }

    public function testARevokedTicketIsRefusedFromTheManifestOnceTheNetworkIsCut(): void
    {
        $catalog = new FixedCredentials(['CODE-1' => Credential::of('T-1', status: CredentialStatus::Revoked)]);
        $manifest = new ManifestIssuer($catalog, new InMemoryCheckInLedger(), $this->clock, minCodeBits: 0)->issue($this->hall, $this->device);
        // The network is cut: the device holds its manifest, and the server's catalog answers nothing any more.
        $catalog->byCode = [];
        $this->clock->sleep(60);

        [$entry] = $manifest->entries;

        self::assertTrue($entry->toArray()[8]);
        self::assertSame(ScanOutcome::Revoked, $manifest->policy->decide($entry->credential, $entry->attendance, $this->hall, Direction::In, $this->clock->now()));
        self::assertSame(ScanOutcome::Revoked, $manifest->policy->decide($entry->credential, $entry->attendance, $this->hall, Direction::Out, $this->clock->now()));
    }

    public function testAnAdmissionMadeOfflineOnAManifestOlderThanTheRevocationIsAConflictOnceBack(): void
    {
        $ledger = new InMemoryCheckInLedger();
        $revoked = new FixedCredentials(['CODE-1' => Credential::of('T-1', status: CredentialStatus::Revoked)]);
        $scan = OfflineScan::of(ScanId::of('s1'), 'T-1', Direction::In, ScanOutcome::Admitted, $this->clock->now()->modify('-60 seconds'));

        $report = new OfflineSync($revoked, $ledger, $this->clock, new AdmissionPolicy())->apply($this->hall, $this->device, [$scan]);

        self::assertSame([['id' => 's1', 'status' => SyncStatus::Conflict->value]], $report->toArray());
        self::assertSame(ScanOutcome::Revoked, $ledger->all()[0]->conflict);
    }

    public function testARefusalOfARevokedTicketMadeOfflineIsRecordedAsTheLedgerDecides(): void
    {
        $ledger = new InMemoryCheckInLedger();
        $revoked = new FixedCredentials(['CODE-1' => Credential::of('T-1', status: CredentialStatus::Revoked)]);
        $scan = OfflineScan::of(ScanId::of('s1'), 'T-1', Direction::In, ScanOutcome::Revoked, $this->clock->now()->modify('-60 seconds'));

        $report = new OfflineSync($revoked, $ledger, $this->clock)->apply($this->hall, $this->device, [$scan]);

        self::assertSame(1, $report->count(SyncStatus::Recorded));
        self::assertSame(0, $ledger->attendance('T-1')->entries);
    }
}
