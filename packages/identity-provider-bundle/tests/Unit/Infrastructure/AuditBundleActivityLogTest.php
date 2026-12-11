<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\Contract\PayloadReader;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleActivityLog;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleRecorder;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingAuditLogReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The events read back from phil/audit-bundle: the account's rows of the segment, from the start of the period, the
 * latest first, an action the bundle does not know skipped, and the payload read through the application's
 * `PayloadReader`, or else as JSON.
 */
#[CoversClass(AuditBundleActivityLog::class)]
final class AuditBundleActivityLogTest extends TestCase
{
    private const string ADA = '01JCZ6Q7Y3W0000000000000AA';

    private const string BOB = '01JCZ6Q7Y3W0000000000000BB';

    public function testTheRowsOfTheAccountInTheSegmentSinceTheStartOfThePeriod(): void
    {
        $reader = new RecordingAuditLogReader([
            ['identity', '2026-11-01 09:00:00', IdentityEventType::SessionOpened->value, self::ADA],
            ['identity', '2026-11-10 09:00:00', IdentityEventType::SessionOpened->value, self::ADA],
            ['identity', '2026-11-10 10:00:00', IdentityEventType::PasskeyAdded->value, self::BOB],
            ['orders', '2026-11-10 11:00:00', 'identity.password.changed', self::ADA],
            ['identity', '2026-11-10 12:00:00', 'order.paid', self::ADA],
            ['identity', '2026-11-10 13:00:00', 'identity.unknown_event', self::ADA],
            ['identity', '2026-11-11 09:00:00', IdentityEventType::PasswordChanged->value, self::ADA],
        ]);
        $log = new AuditBundleActivityLog(new AuditLog($reader));

        $entries = [...$log->entries(self::ADA, new DateTimeImmutable('2026-11-10 09:00:00'))];

        self::assertEquals([
            new ActivityEntry(IdentityEventType::PasswordChanged, new DateTimeImmutable('2026-11-11 09:00:00')),
            new ActivityEntry(IdentityEventType::SessionOpened, new DateTimeImmutable('2026-11-10 09:00:00')),
        ], $entries);
        self::assertSame(self::ADA, $reader->queries[0]->actor);
        self::assertSame(AuditBundleRecorder::SEGMENT, $reader->queries[0]->segment);
        self::assertSame('identity.', $reader->queries[0]->action);
        self::assertTrue($reader->queries[0]->actionIsPrefix);
    }

    public function testAnotherSegmentAndThePayloadThroughItsReader(): void
    {
        $reader = new RecordingAuditLogReader([
            ['accounts', '2026-11-10 09:00:00', IdentityEventType::SessionOpened->value, self::ADA],
            ['identity', '2026-11-10 10:00:00', IdentityEventType::SessionClosed->value, self::ADA],
        ]);
        $payloads = new class implements PayloadReader {
            #[Override]
            public function fields(AuditRow $row): array
            {
                return ['session' => $row->payload];
            }
        };

        $entries = [...new AuditBundleActivityLog(new AuditLog($reader), $payloads, 'accounts')->entries(self::ADA, new DateTimeImmutable('2026-11-01'))];

        self::assertEquals([new ActivityEntry(IdentityEventType::SessionOpened, new DateTimeImmutable('2026-11-10 09:00:00'), ['session' => 'payload'])], $entries);
    }

    public function testWithoutAReaderOfItsOwnThePayloadIsReadAsJson(): void
    {
        $reader = new RecordingAuditLogReader([
            ['identity', '2026-11-10 09:00:00', IdentityEventType::SessionOpened->value, self::ADA, '{"action":"identity.session.opened","device":"Firefox on Linux","risky":false,"session":"s1"}'],
            ['identity', '2026-11-10 10:00:00', IdentityEventType::SessionClosed->value, self::ADA, 'session=s1'],
        ]);

        $entries = [...new AuditBundleActivityLog(new AuditLog($reader))->entries(self::ADA, new DateTimeImmutable('2026-11-01'))];

        self::assertSame([], $entries[0]->fields);
        self::assertSame('Firefox on Linux', $entries[1]->device());
        self::assertSame('s1', $entries[1]->session());
    }

    public function testAPayloadOfAVersionTheReaderDoesNotReadComesWithoutFields(): void
    {
        $reader = new RecordingAuditLogReader([['identity', '2026-11-10 09:00:00', IdentityEventType::SessionOpened->value, self::ADA]]);
        $payloads = new class implements PayloadReader {
            #[Override]
            public function fields(AuditRow $row): ?array
            {
                return null;
            }
        };

        $entries = [...new AuditBundleActivityLog(new AuditLog($reader), $payloads)->entries(self::ADA, new DateTimeImmutable('2026-11-01'))];

        self::assertSame([], $entries[0]->fields);
    }
}
