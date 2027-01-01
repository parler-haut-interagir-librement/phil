<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application\Activity;

use DateTimeImmutable;
use LogicException;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;
use Phil\IdentityProviderBundle\Application\Activity\ActivityKind;
use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Application\Contract\ActivityLog;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\MemoryActivity;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecentActivity::class)]
#[CoversClass(ActivityEntry::class)]
#[CoversClass(ActivityKind::class)]
#[CoversClass(IdentityEventType::class)]
final class RecentActivityTest extends TestCase
{
    public function testTheEventsOfTheAccountTheLatestFirstThoseThePageLeavesOutSkipped(): void
    {
        $services = new Services();
        $log = new MemoryActivity($services->clock);
        $ada = $services->account();
        $bob = $services->account('bob@example.com');

        $log->record(IdentityEventType::SessionOpened->value, $ada->id(), ['session' => 's1', 'risky' => false]);
        $log->record(IdentityEventType::TokensIssued->value, $ada->id(), ['client' => 'app']);
        $log->record(IdentityEventType::PasskeyAdded->value, $bob->id());

        $services->clock->modify('+1 minute');
        $log->record(IdentityEventType::PasswordChanged->value, $ada->id());

        $entries = new RecentActivity($log, $services->clock)->of($ada);

        self::assertSame([IdentityEventType::PasswordChanged, IdentityEventType::SessionOpened], array_map(static fn (ActivityEntry $entry): IdentityEventType => $entry->type, $entries));
        self::assertSame([ActivityKind::Change, ActivityKind::SignIn], array_map(static fn (ActivityEntry $entry): ?ActivityKind => $entry->kind(), $entries));
        self::assertEquals($services->clock->now(), $entries[0]->at);
        self::assertSame('s1', $entries[1]->session());
        self::assertSame(['session' => 's1', 'risky' => false], $entries[1]->fields);
        self::assertNull($entries[0]->session());
    }

    public function testThePeriodEndsThatManyDaysAgoItsFirstInstantIncluded(): void
    {
        $services = new Services();
        $log = new MemoryActivity($services->clock);
        $account = $services->account();

        $log->record(IdentityEventType::SignInFailed->value, $account->id(), ['failures' => 1]);
        $services->clock->modify('+1 second');
        $log->record(IdentityEventType::SessionOpened->value, $account->id());
        $services->clock->modify('+30 days');

        self::assertCount(2, new RecentActivity($log, $services->clock, 31)->of($account));
        self::assertCount(1, new RecentActivity($log, $services->clock, 30)->of($account));
        $services->clock->modify('+1 second');
        self::assertCount(0, new RecentActivity($log, $services->clock, 30)->of($account));
        self::assertCount(2, new RecentActivity($log, $services->clock)->of($account));
    }

    public function testNoMoreThanTheLimitIsShownAndNothingAfterItIsRead(): void
    {
        $services = new Services();
        $account = $services->account();
        $at = $services->clock->now();
        $log = $this->log([
            new ActivityEntry(IdentityEventType::SessionOpened, $at),
            new ActivityEntry(IdentityEventType::TokensIssued, $at),
            new ActivityEntry(IdentityEventType::SessionClosed, $at),
        ]);

        self::assertSame([IdentityEventType::SessionOpened], array_column(new RecentActivity($log, $services->clock, limit: 1)->of($account), 'type'));
        self::assertSame([IdentityEventType::SessionOpened, IdentityEventType::SessionClosed], array_column(new RecentActivity($log, $services->clock, limit: 2)->of($account), 'type'));
    }

    public function testNoMoreThanMaxReadEventsAreRead(): void
    {
        $services = new Services();
        $account = $services->account();
        $at = $services->clock->now();
        $entries = [
            new ActivityEntry(IdentityEventType::TokensIssued, $at),
            new ActivityEntry(IdentityEventType::TokensIssued, $at),
            new ActivityEntry(IdentityEventType::SessionOpened, $at),
            new ActivityEntry(IdentityEventType::SessionClosed, $at),
        ];

        self::assertSame([], new RecentActivity($this->log(\array_slice($entries, 0, 2)), $services->clock, maxRead: 2)->of($account));
        self::assertSame([IdentityEventType::SessionOpened], array_column(new RecentActivity($this->log(\array_slice($entries, 0, 3)), $services->clock, maxRead: 3)->of($account), 'type'));
        self::assertSame([IdentityEventType::SessionOpened], array_column(new RecentActivity($this->log($entries), $services->clock, maxRead: 3)->of($account), 'type'));
    }

    public function testTheDefaults(): void
    {
        self::assertSame(90, RecentActivity::DEFAULT_DAYS);
        self::assertSame(50, RecentActivity::DEFAULT_LIMIT);
        self::assertSame(5000, RecentActivity::DEFAULT_MAX_READ);

        $services = new Services();
        $account = $services->account();
        $at = $services->clock->now();
        $many = array_fill(0, 60, new ActivityEntry(IdentityEventType::SessionOpened, $at));

        self::assertCount(50, new RecentActivity($this->log($many), $services->clock)->of($account));
    }

    public function testASessionIsReadOnlyAsAString(): void
    {
        $at = new DateTimeImmutable('2026-11-14 10:00:00');

        self::assertSame('abc', new ActivityEntry(IdentityEventType::SessionOpened, $at, ['session' => 'abc'])->session());
        self::assertNull(new ActivityEntry(IdentityEventType::SessionOpened, $at, ['session' => 12])->session());
        self::assertNull(new ActivityEntry(IdentityEventType::SessionOpened, $at)->session());
    }

    #[DataProvider('kinds')]
    public function testWhereEachEventIsShown(IdentityEventType $type, ?ActivityKind $kind): void
    {
        self::assertSame($kind, $type->activityKind());
    }

    /**
     * @return iterable<string, array{IdentityEventType, ?ActivityKind}>
     */
    public static function kinds(): iterable
    {
        $kinds = [
            ActivityKind::SignIn->value => [IdentityEventType::SessionOpened, IdentityEventType::SessionClosed, IdentityEventType::SignInFailed, IdentityEventType::AccountLocked, IdentityEventType::RiskySignIn, IdentityEventType::CodeFailed, IdentityEventType::CodesLocked, IdentityEventType::RecoveryCodeUsed, IdentityEventType::LoginLinkSent, IdentityEventType::TokenReuseDetected],
            ActivityKind::Device->value => [IdentityEventType::PasskeyAdded, IdentityEventType::PasskeyRemoved, IdentityEventType::TotpEnabled, IdentityEventType::TotpDisabled, IdentityEventType::PhoneVerified, IdentityEventType::PhoneRemoved, IdentityEventType::IdentityLinked, IdentityEventType::IdentityUnlinked],
            ActivityKind::Change->value => [IdentityEventType::AccountRegistered, IdentityEventType::RegistrationForKnownEmail, IdentityEventType::EmailChangeRequested, IdentityEventType::EmailChanged, IdentityEventType::AccountRenamed, IdentityEventType::AccountStateChanged, IdentityEventType::AddressSet, IdentityEventType::AddressRemoved, IdentityEventType::LinksRevoked, IdentityEventType::PasswordChanged, IdentityEventType::PasswordResetRequested, IdentityEventType::PasswordReset, IdentityEventType::RecoveryCodesGenerated, IdentityEventType::ConsentGranted, IdentityEventType::ConsentWithdrawn, IdentityEventType::UnprovenMethodsRemoved],
            'none' => [IdentityEventType::EmailVerified, IdentityEventType::AddressVerified, IdentityEventType::AccountErased, IdentityEventType::TokensIssued, IdentityEventType::TokenRevoked, IdentityEventType::ClientRegistered, IdentityEventType::ClientKeysReplaced, IdentityEventType::SigningKeyRotated],
        ];
        $seen = [];

        foreach ($kinds as $kind => $types) {
            foreach ($types as $type) {
                $seen[] = $type;

                yield $type->value => [$type, ActivityKind::tryFrom($kind)];
            }
        }

        if (\count($seen) !== \count(IdentityEventType::cases())) {
            throw new LogicException('Every event type is listed once.');
        }
    }

    /**
     * A log that answers these entries and fails when read past them.
     *
     * @param list<ActivityEntry> $entries
     */
    private function log(array $entries): ActivityLog
    {
        return new readonly class($entries) implements ActivityLog {
            /**
             * @param list<ActivityEntry> $entries
             */
            public function __construct(
                private array $entries,
            ) {
            }

            public function entries(string $accountId, DateTimeImmutable $since): iterable
            {
                yield from $this->entries;

                throw new LogicException('Read past the end.');
            }
        };
    }
}
