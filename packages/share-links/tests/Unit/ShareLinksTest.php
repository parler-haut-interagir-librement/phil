<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\RenewsPasswordHash;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\Exception\SharingRefused;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\IssuedLink;
use Phil\ShareLinks\NoHierarchy;
use Phil\ShareLinks\Opening;
use Phil\ShareLinks\Refusal;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\ShareLinkStatus;
use Phil\ShareLinks\SharingAllowed;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinks\VisitCount;
use Phil\ShareLinks\Visitor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareLinks::class)]
#[CoversClass(IssuedLink::class)]
#[CoversClass(Opening::class)]
#[CoversClass(NoHierarchy::class)]
#[CoversClass(SharingAllowed::class)]
#[CoversClass(SharingRefused::class)]
#[CoversClass(InvalidShareLink::class)]
final class ShareLinksTest extends TestCase
{
    private const string SECRET = 'a secret of at least thirty-two bytes';

    private InMemoryShareLinkStore $store;

    private InMemoryVisitStore $visits;

    /** @var array<string, string> the parent of each resource, by "type:id" */
    private array $parents = [];

    /** @var list<string> the resources sharing is turned off for, as "type:id" */
    private array $disabled = [];

    private RecordingThresholdListener $listener;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryShareLinkStore();
        $this->visits = new InMemoryVisitStore();
        $this->listener = new RecordingThresholdListener();
    }

    public function testItCreatesALinkThatExpiresAfterThirtyDaysByDefault(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        self::assertTrue(TokenHasher::isWellFormed($issued->token));
        self::assertSame(new TokenHasher(self::SECRET)->hash($issued->token), $issued->link->tokenHash);
        self::assertSame('l1', $issued->link->id);
        self::assertSame('Press', $issued->link->label);
        self::assertTrue($issued->link->resource->equals($this->document('42')));
        self::assertFalse($issued->link->includesDescendants);
        self::assertSame('owner', $issued->link->createdBy);
        self::assertEquals($this->at('09:00'), $issued->link->createdAt);
        self::assertEquals(new DateTimeImmutable('2027-01-14T09:00:00Z'), $issued->link->expiresAt);
        self::assertFalse($issued->link->requiresPassword());
        self::assertNull($issued->link->alertThreshold);
        self::assertSame($issued->link, $this->store->get('l1'));
    }

    public function testTheDefaultLifetimeIsTheApplications(): void
    {
        $links = new ShareLinks($this->store, $this->visits, $this->salts(), new TokenHasher(self::SECRET), defaultLifetime: new DateInterval('P7D'));

        $issued = $links->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        self::assertEquals(new DateTimeImmutable('2026-12-22T09:00:00Z'), $issued->link->expiresAt);
    }

    public function testAnExpiryGivenWinsAndANeverExpiringLinkIsAskedForExplicitly(): void
    {
        $dated = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), expiresAt: $this->at('18:00'));
        $open = $this->links()->create('l2', 'Archive', $this->document('42'), 'owner', $this->at('09:00'), neverExpires: true, includeDescendants: true, alertThreshold: 5);

        self::assertEquals($this->at('18:00'), $dated->link->expiresAt);
        self::assertNull($open->link->expiresAt);
        self::assertTrue($open->link->includesDescendants);
        self::assertSame(5, $open->link->alertThreshold);
        self::assertNotSame($dated->token, $open->token);
    }

    public function testANeverExpiringLinkTakesNoExpiry(): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: a link that never expires has no expiry.');

        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), expiresAt: $this->at('18:00'), neverExpires: true);
    }

    public function testAnIdIsNotReused(): void
    {
        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: the id "l1" is taken.');

        $this->links()->create('l1', 'Testers', $this->document('43'), 'owner', $this->at('09:00'));
    }

    public function testAnEmptyPasswordIsRefused(): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: a password is not empty.');

        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: '');
    }

    public function testThePasswordIsKeptOnlyAsItsHash(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: 'opensesame');

        self::assertTrue($issued->link->requiresPassword());
        self::assertNotSame('opensesame', $issued->link->passwordHash);
        self::assertTrue(password_verify('opensesame', (string) $issued->link->passwordHash));
        self::assertSame(['cost' => 4], password_get_info((string) $issued->link->passwordHash)['options']);
    }

    public function testNoLinkIsCreatedWhereSharingIsTurnedOff(): void
    {
        $this->parents['document:42'] = 'folder:press';
        $this->disabled = ['folder:press'];

        try {
            $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
            self::fail('A link was created inside a folder that does not share.');
        } catch (SharingRefused $sharingRefused) {
            self::assertSame('The sharing is refused: sharing is turned off for the resource or a container above it.', $sharingRefused->getMessage());
        }

        self::assertNull($this->store->get('l1'));
    }

    public function testNoLinkIsCreatedForAResourceThatDoesNotShare(): void
    {
        $this->disabled = ['document:42'];

        $this->expectException(SharingRefused::class);

        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
    }

    public function testTheTokenOpensItsResourceAndCountsTheVisit(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        $opening = $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertTrue($opening->isGranted());
        self::assertNull($opening->refusal);
        self::assertSame($issued->link, $opening->link);
        self::assertEquals(new VisitCount(1, 1), $this->links()->visits('l1'));
    }

    public function testARequestThatIsNotAVisitIsNotCounted(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('10:00'))->isGranted());
        self::assertEquals(new VisitCount(0, 0), $this->links()->visits('l1'));
    }

    public function testAnUnknownOrMalformedTokenOpensNothing(): void
    {
        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        foreach ([TokenHasher::generate(), 'not a token', ''] as $token) {
            $opening = $this->links()->open($token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

            self::assertFalse($opening->isGranted());
            self::assertSame(Refusal::UnknownLink, $opening->refusal);
            self::assertNull($opening->link);
        }

        self::assertEquals(new VisitCount(0, 0), $this->links()->visits('l1'));
    }

    public function testATokenHashedWithAnotherSecretOpensNothing(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
        $other = new ShareLinks($this->store, $this->visits, $this->salts(), new TokenHasher(str_repeat('x', 32)));

        self::assertSame(Refusal::UnknownLink, $other->open($issued->token, $this->document('42'), $this->at('10:00'))->refusal);
    }

    public function testAnExpiredLinkSaysSoAndCountsNothing(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), expiresAt: $this->at('18:00'));

        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('17:59'))->isGranted());

        $opening = $this->links()->open($issued->token, $this->document('42'), $this->at('18:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertSame(Refusal::Expired, $opening->refusal);
        self::assertSame($issued->link, $opening->link);
        self::assertEquals(new VisitCount(0, 0), $this->links()->visits('l1'));
    }

    public function testARevokedLinkSaysSoEvenAfterItsExpiry(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), expiresAt: $this->at('18:00'));

        $revoked = $this->links()->revoke('l1', 'admin', $this->at('12:00'));

        self::assertSame(ShareLinkStatus::Revoked, $revoked->status($this->at('12:00')));
        self::assertSame('admin', $revoked->revokedBy);
        self::assertEquals($revoked, $this->store->get('l1'));
        self::assertSame(Refusal::Revoked, $this->links()->open($issued->token, $this->document('42'), $this->at('12:00'))->refusal);
        self::assertSame(Refusal::Revoked, $this->links()->open($issued->token, $this->document('42'), $this->at('19:00'))->refusal);
    }

    public function testARevokedLinkKeepsItsFirstRevocation(): void
    {
        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
        $first = $this->links()->revoke('l1', 'owner', $this->at('12:00'));

        $again = $this->links()->revoke('l1', 'admin', $this->at('13:00'));

        self::assertEquals($first, $again);
        self::assertEquals($first, $this->store->get('l1'));
    }

    public function testRevokingAnUnknownLinkIsRefused(): void
    {
        $this->expectException(SharingRefused::class);
        $this->expectExceptionMessageIs('The sharing is refused: no link has the id "l9".');

        $this->links()->revoke('l9', 'owner', $this->at('12:00'));
    }

    public function testAPasswordIsAskedForThenChecked(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: 'opensesame');

        $required = $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));
        $wrong = $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), 'open sesame', $this->visitor('203.0.113.7'));
        $right = $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), 'opensesame', $this->visitor('203.0.113.7'));

        self::assertSame(Refusal::PasswordRequired, $required->refusal);
        self::assertSame($issued->link, $required->link);
        self::assertSame(Refusal::WrongPassword, $wrong->refusal);
        self::assertTrue($right->isGranted());
        self::assertEquals(new VisitCount(1, 1), $this->links()->visits('l1'));
    }

    public function testAPasswordLongerThanBcryptReadsIsCheckedWhole(): void
    {
        $long = str_repeat('a', 72);
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: $long.'right');

        self::assertSame(Refusal::WrongPassword, $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), $long.'wrong')->refusal);
        self::assertSame(Refusal::WrongPassword, $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), $long)->refusal);
        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), $long.'right')->isGranted());
    }

    public function testAPasswordIsCheckedPastANullByte(): void
    {
        $plain = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: 'opensesame');
        $withNull = $this->links()->create('l2', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: "open\0sesame");

        self::assertSame(Refusal::WrongPassword, $this->links()->open($plain->token, $this->document('42'), $this->at('10:00'), "opensesame\0wrong")->refusal);
        self::assertSame(Refusal::WrongPassword, $this->links()->open($withNull->token, $this->document('42'), $this->at('10:00'), "open\0wrong")->refusal);
        self::assertTrue($this->links()->open($withNull->token, $this->document('42'), $this->at('10:00'), "open\0sesame")->isGranted());
    }

    public function testAPasswordIsBoundedInLength(): void
    {
        $longest = str_repeat('a', 4096);
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: $longest);

        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), $longest)->isGranted());
        self::assertSame(Refusal::WrongPassword, $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), $longest.'a')->refusal);

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: a password holds at most 4096 bytes.');

        $this->links()->create('l2', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: $longest.'a');
    }

    public function testAHashOfAnEarlierVersionStillOpensAndIsRenewedByTheRightPassword(): void
    {
        [$token, $old] = $this->linkOfAnEarlierVersion('opensesame');

        self::assertSame(Refusal::WrongPassword, $this->links()->open($token, $this->document('42'), $this->at('10:00'), 'guess')->refusal);
        self::assertSame(Refusal::OutsideScope, $this->links()->open($token, $this->document('43'), $this->at('10:00'), 'opensesame')->refusal);
        self::assertSame($old, $this->store->get('l1'));

        $opening = $this->links()->open($token, $this->document('42'), $this->at('10:00'), 'opensesame');

        self::assertTrue($opening->isGranted());
        $renewed = $this->store->get('l1');
        self::assertEquals($renewed, $opening->link);
        self::assertSame(['cost' => 4], password_get_info((string) $renewed?->passwordHash)['options']);

        self::assertTrue($this->links()->open($token, $this->document('42'), $this->at('10:00'), 'opensesame')->isGranted());
        self::assertSame($renewed, $this->store->get('l1'));
    }

    public function testALongPasswordHashedByAnEarlierVersionNoLongerOpens(): void
    {
        $password = str_repeat('a', 72).'right';
        [$token, $old] = $this->linkOfAnEarlierVersion($password);

        self::assertSame(Refusal::WrongPassword, $this->links()->open($token, $this->document('42'), $this->at('10:00'), $password)->refusal);
        self::assertSame($old, $this->store->get('l1'));
    }

    public function testRenewingAHashKeepsTheAlertOfTheSameOpening(): void
    {
        [$token] = $this->linkOfAnEarlierVersion('opensesame', alertThreshold: 1);

        $this->links()->open($token, $this->document('42'), $this->at('10:00'), 'opensesame', $this->visitor('203.0.113.7'));

        $link = $this->store->get('l1');
        self::assertEquals($this->at('10:00'), $link?->alertedAt);
        self::assertSame(['cost' => 4], password_get_info((string) $link?->passwordHash)['options']);
    }

    public function testRenewingAHashDoesNotUndoARevocationMadeMeanwhile(): void
    {
        [$token, $old] = $this->linkOfAnEarlierVersion('opensesame');
        $stale = new readonly class($this->store, $old) implements ShareLinkStore, RenewsPasswordHash {
            public function __construct(private InMemoryShareLinkStore $store, private ShareLink $asRead)
            {
            }

            #[Override]
            public function get(string $id): ShareLink
            {
                return $this->asRead;
            }

            #[Override]
            public function findByTokenHash(string $tokenHash): ShareLink
            {
                return $this->asRead;
            }

            #[Override]
            public function save(ShareLink $link): void
            {
                $this->store->save($link);
            }

            #[Override]
            public function forResource(SharedResource $resource): array
            {
                return $this->store->forResource($resource);
            }

            #[Override]
            public function renewPasswordHash(string $id, string $current, string $renewed): bool
            {
                return $this->store->renewPasswordHash($id, $current, $renewed);
            }
        };
        $this->store->save($old->revoked('owner', $this->at('09:59')));

        $this->linksOver($stale)->open($token, $this->document('42'), $this->at('10:00'), 'opensesame');

        self::assertSame('owner', $this->store->get('l1')?->revokedBy);
        self::assertNotSame($old->passwordHash, $this->store->get('l1')->passwordHash);
    }

    public function testAnotherRenewalOfTheHashWins(): void
    {
        [$token, $old] = $this->linkOfAnEarlierVersion('opensesame');
        $store = self::createStub(RenewingStore::class);
        $store->method('findByTokenHash')->willReturn($old);
        $store->method('renewPasswordHash')->willReturn(false);

        self::assertSame($old, $this->linksOver($store)->open($token, $this->document('42'), $this->at('10:00'), 'opensesame')->link);
    }

    public function testAStoreThatDoesNotRenewHashesStillOpensItsLinks(): void
    {
        [$token, $old] = $this->linkOfAnEarlierVersion('opensesame');
        $store = $this->createMock(ShareLinkStore::class);
        $store->method('findByTokenHash')->willReturn($old);
        $store->expects($this->never())->method('save');

        self::assertSame($old, $this->linksOver($store)->open($token, $this->document('42'), $this->at('10:00'), 'opensesame')->link);
    }

    public function testWithoutThePasswordAVisitorLearnsNothingOfTheScopeOrThePolicy(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), password: 'opensesame');
        $this->disabled = ['document:42'];

        self::assertSame(Refusal::PasswordRequired, $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'))->refusal);
        self::assertSame(Refusal::WrongPassword, $this->links()->open($issued->token, $this->document('43'), $this->at('10:00'), 'guess')->refusal);
    }

    public function testALinkOpensItsOwnResourceOnly(): void
    {
        $this->parents['document:43'] = 'document:42';
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        $opening = $this->links()->open($issued->token, $this->document('43'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertSame(Refusal::OutsideScope, $opening->refusal);
        self::assertEquals(new VisitCount(0, 0), $this->links()->visits('l1'));
    }

    public function testALinkToASubtreeOpensEveryDescendantAndNothingAbove(): void
    {
        $this->parents = ['document:43' => 'document:42', 'document:44' => 'document:43', 'document:42' => 'folder:press', 'document:50' => 'folder:press'];
        $issued = $this->links()->create('l1', 'Handbook', $this->document('42'), 'owner', $this->at('09:00'), includeDescendants: true);

        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('10:00'))->isGranted());
        self::assertTrue($this->links()->open($issued->token, $this->document('43'), $this->at('10:00'))->isGranted());
        self::assertTrue($this->links()->open($issued->token, $this->document('44'), $this->at('10:00'))->isGranted());
        self::assertSame(Refusal::OutsideScope, $this->links()->open($issued->token, new SharedResource('folder', 'press'), $this->at('10:00'))->refusal);
        self::assertSame(Refusal::OutsideScope, $this->links()->open($issued->token, $this->document('50'), $this->at('10:00'))->refusal);
    }

    public function testTurningSharingOffForAContainerClosesItsLinksUntilItIsTurnedBackOn(): void
    {
        $this->parents = ['document:43' => 'document:42', 'document:42' => 'folder:press'];
        $issued = $this->links()->create('l1', 'Handbook', $this->document('42'), 'owner', $this->at('09:00'), includeDescendants: true);

        $this->disabled = ['folder:press'];
        self::assertSame(Refusal::SharingDisabled, $this->links()->open($issued->token, $this->document('43'), $this->at('10:00'))->refusal);
        self::assertSame(Refusal::SharingDisabled, $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'))->refusal);

        $this->disabled = ['document:43'];
        self::assertSame(Refusal::SharingDisabled, $this->links()->open($issued->token, $this->document('43'), $this->at('10:00'))->refusal);
        self::assertTrue($this->links()->open($issued->token, $this->document('42'), $this->at('10:00'))->isGranted());

        $this->disabled = [];
        self::assertTrue($this->links()->open($issued->token, $this->document('43'), $this->at('10:00'))->isGranted());
    }

    public function testALinkKeepsWorkingAfterItsResourceIsPublished(): void
    {
        $issued = $this->links()->create('l1', 'Preview', $this->document('42'), 'owner', $this->at('09:00'));

        // Publishing is the application's: nothing the library reads changes with it.
        self::assertTrue($this->links()->open($issued->token, $this->document('42'), new DateTimeImmutable('2026-12-20T10:00:00Z'))->isGranted());
    }

    public function testVisitsAreCountedInTotalAndByDistinctVisitorsOfTheDay(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
        $links = $this->links();

        $links->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));
        $links->open($issued->token, $this->document('42'), $this->at('11:00'), visitor: $this->visitor('203.0.113.7'));
        $links->open($issued->token, $this->document('42'), $this->at('11:00'), visitor: $this->visitor('203.0.113.8'));
        $links->open($issued->token, $this->document('42'), $this->at('11:00'), visitor: new Visitor('203.0.113.8', 'Another browser'));
        $links->open($issued->token, $this->document('42'), new DateTimeImmutable('2026-12-16T10:00:00Z'), visitor: $this->visitor('203.0.113.7'));

        self::assertEquals(new VisitCount(5, 4), $links->visits('l1'));
    }

    public function testTheDayOfAVisitIsTheUtcDate(): void
    {
        $salts = new class implements DailySalts {
            /** @var list<string> */
            public array $days = [];

            #[Override]
            public function saltFor(string $day): string
            {
                $this->days[] = $day;

                return 'salt';
            }
        };
        $links = new ShareLinks($this->store, $this->visits, $salts, new TokenHasher(self::SECRET));
        $issued = $links->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        $links->open($issued->token, $this->document('42'), new DateTimeImmutable('2026-12-15T22:30:00', new DateTimeZone('America/Toronto')), visitor: $this->visitor('203.0.113.7'));

        self::assertSame(['2026-12-16'], $salts->days);
    }

    public function testTheFingerprintKeepsNoAddressAndChangesWithTheSalt(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
        $visits = new class implements VisitStore {
            /** @var list<array{string, string, string}> */
            public array $recorded = [];

            #[Override]
            public function record(string $linkId, string $day, string $fingerprint): void
            {
                $this->recorded[] = [$linkId, $day, $fingerprint];
            }

            #[Override]
            public function count(string $linkId): VisitCount
            {
                return new VisitCount(\count($this->recorded), 0);
            }
        };
        $links = new ShareLinks($this->store, $visits, $this->salts(), new TokenHasher(self::SECRET));

        $links->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: new Visitor('203.0.113.7', 'Browser'));

        self::assertSame([['l1', '2026-12-15', hash_hmac('sha256', "l1\x00203.0.113.7\x00Browser", 'salt of 2026-12-15')]], $visits->recorded);
    }

    public function testTheOwnerIsToldOnceWhenTheThresholdIsReached(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 2);
        $links = $this->links();

        $first = $links->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));
        self::assertSame([], $this->listener->alerts());
        self::assertNull($first->link?->alertedAt);

        $second = $links->open($issued->token, $this->document('42'), $this->at('11:00'), visitor: $this->visitor('203.0.113.8'));
        $links->open($issued->token, $this->document('42'), $this->at('12:00'), visitor: $this->visitor('203.0.113.9'));

        self::assertCount(1, $this->listener->alerts());
        [$alerted, $count] = $this->listener->alerts()[0];
        self::assertEquals($this->at('11:00'), $alerted->alertedAt);
        self::assertEquals(new VisitCount(2, 2), $count);
        self::assertSame($alerted, $second->link);
        self::assertEquals($this->at('11:00'), $this->store->get('l1')?->alertedAt);
    }

    public function testWithoutAListenerTheAlertIsStillRecorded(): void
    {
        $links = new ShareLinks($this->store, $this->visits, $this->salts(), new TokenHasher(self::SECRET));
        $issued = $links->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 1);

        $links->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertEquals($this->at('10:00'), $this->store->get('l1')?->alertedAt);
    }

    public function testAnAlertDoesNotUndoARevocationMadeMeanwhile(): void
    {
        foreach ([$this->store, new PlainStore($this->store)] as $i => $store) {
            $id = 'l'.$i;
            $links = $this->linksIn($store, new InterruptedVisits(fn (): ShareLink => $this->links()->revoke($id, 'owner', $this->at('10:00'))));
            $issued = $links->create($id, 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 1);

            $opening = $links->open($issued->token, $this->document('42'), $this->at('09:59'), visitor: $this->visitor('203.0.113.7'));

            self::assertSame(Refusal::Revoked, $opening->refusal);
            self::assertEquals($issued->link->revoked('owner', $this->at('10:00')), $opening->link);
            self::assertEquals($issued->link->revoked('owner', $this->at('10:00')), $this->store->get($id));
            self::assertSame([], $this->listener->alerts());
        }
    }

    public function testTwoOpeningsAtTheThresholdTellTheOwnerOnce(): void
    {
        foreach ([$this->store, new PlainStore($this->store)] as $i => $store) {
            $id = 'l'.$i;
            $links = $this->linksIn($store, new InterruptedVisits(fn (): bool => $this->store->markAlerted($id, $this->at('10:00'))));
            $issued = $links->create($id, 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 1);

            $opening = $links->open($issued->token, $this->document('42'), $this->at('10:01'), visitor: $this->visitor('203.0.113.7'));

            self::assertTrue($opening->isGranted());
            self::assertEquals($issued->link->alerted($this->at('10:00')), $opening->link);
            self::assertEquals($opening->link, $this->store->get($id));
            self::assertSame([], $this->listener->alerts());
        }
    }

    public function testAStoreThatOnlySavesWholeLinksStillAlertsAndRevokes(): void
    {
        $links = $this->linksIn(new PlainStore($this->store), $this->visits);
        $issued = $links->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 1);

        $opening = $links->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertEquals($issued->link->alerted($this->at('10:00')), $opening->link);
        self::assertEquals($opening->link, $this->store->get('l1'));
        self::assertCount(1, $this->listener->alerts());

        $revoked = $links->revoke('l1', 'owner', $this->at('11:00'));

        self::assertEquals($issued->link->alerted($this->at('10:00'))->revoked('owner', $this->at('11:00')), $revoked);
        self::assertEquals($revoked, $this->store->get('l1'));
        self::assertEquals($revoked, $links->revoke('l1', 'admin', $this->at('12:00')));
        self::assertEquals($revoked, $this->store->get('l1'));
    }

    public function testAStoreThatMarksItsLinksNeverSavesTheWholeLinkAgain(): void
    {
        [, $link] = $this->linkOfAnEarlierVersion('opensesame', alertThreshold: 1);
        $store = self::createMock(MarkingStore::class);
        $store->method('findByTokenHash')->willReturn($link);
        $store->method('get')->willReturn($link);
        $store->method('markAlerted')->willReturn(true);
        $store->method('markRevoked')->willReturn(true);
        $store->expects(self::never())->method('save');
        $links = $this->linksIn($store, new InterruptedVisits(static fn (): null => null));

        $links->open(TokenHasher::generate(), $this->document('42'), $this->at('10:00'), 'opensesame', $this->visitor('203.0.113.7'));
        $links->revoke('l1', 'owner', $this->at('11:00'));

        self::assertCount(1, $this->listener->alerts());
    }

    public function testALinkGoneWhileItOpensIsNotSavedAgain(): void
    {
        [, $link] = $this->linkOfAnEarlierVersion('opensesame', alertThreshold: 1);
        $store = self::createMock(ShareLinkStore::class);
        $store->method('findByTokenHash')->willReturn($link);
        $store->method('get')->willReturn(null);
        $store->expects(self::never())->method('save');

        $opening = $this->linksIn($store, new InterruptedVisits(static fn (): null => null))->open(TokenHasher::generate(), $this->document('42'), $this->at('10:00'), 'opensesame', $this->visitor('203.0.113.7'));

        self::assertSame($link, $opening->link);
        self::assertSame([], $this->listener->alerts());
    }

    public function testTheFirstOfTwoRevocationsIsKept(): void
    {
        [, $link] = $this->linkOfAnEarlierVersion('opensesame');
        $first = $link->revoked('admin', $this->at('10:00'));
        $store = self::createStub(MarkingStore::class);
        $store->method('get')->willReturn($link, $first);
        $store->method('markRevoked')->willReturn(false);

        self::assertSame($first, $this->linksIn($store, $this->visits)->revoke('l1', 'owner', $this->at('10:01')));
    }

    public function testRevokingALinkGoneMeanwhileIsRefused(): void
    {
        [, $link] = $this->linkOfAnEarlierVersion('opensesame');
        $store = self::createStub(MarkingStore::class);
        $store->method('get')->willReturn($link, null);
        $store->method('markRevoked')->willReturn(false);

        $this->expectExceptionMessageIs('The sharing is refused: no link has the id "l1".');

        $this->linksIn($store, $this->visits)->revoke('l1', 'owner', $this->at('10:00'));
    }

    public function testARevocationDoesNotUndoAnAlertRecordedMeanwhile(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'), alertThreshold: 1);
        self::assertTrue($this->store->markAlerted('l1', $this->at('10:00')));

        $this->links()->revoke('l1', 'owner', $this->at('11:00'));

        self::assertEquals($issued->link->alerted($this->at('10:00'))->revoked('owner', $this->at('11:00')), $this->store->get('l1'));
    }

    private function linksIn(ShareLinkStore $store, VisitStore $visits): ShareLinks
    {
        return new ShareLinks($store, $visits, $this->salts(), new TokenHasher(self::SECRET), listener: $this->listener, passwordOptions: ['cost' => 4]);
    }

    public function testALinkWithoutThresholdIsNeverAlerted(): void
    {
        $issued = $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));

        $this->links()->open($issued->token, $this->document('42'), $this->at('10:00'), visitor: $this->visitor('203.0.113.7'));

        self::assertSame([], $this->listener->alerts());
        self::assertNull($this->store->get('l1')?->alertedAt);
    }

    public function testTheLinksOfAResourceAreListedInAnyState(): void
    {
        $this->links()->create('l1', 'Press', $this->document('42'), 'owner', $this->at('09:00'));
        $this->links()->create('l2', 'Testers', $this->document('42'), 'owner', $this->at('09:00'));
        $this->links()->create('l3', 'Elsewhere', $this->document('43'), 'owner', $this->at('09:00'));
        $this->links()->revoke('l2', 'owner', $this->at('10:00'));

        self::assertSame(['l1', 'l2'], array_map(static fn (ShareLink $link): string => $link->id, $this->links()->linksFor($this->document('42'))));
    }

    public function testTheDefaultsShareEverythingWithoutContainers(): void
    {
        self::assertSame([], new NoHierarchy()->ancestorsOf($this->document('42')));
        self::assertTrue(new SharingAllowed()->allowsSharing($this->document('42')));
    }

    /**
     * @return array{string, ShareLink} the token and the link, its password hashed as version 0.1.0 did
     */
    private function linkOfAnEarlierVersion(string $password, ?int $alertThreshold = null): array
    {
        $token = TokenHasher::generate();
        $link = new ShareLink(
            'l1',
            'Press',
            $this->document('42'),
            false,
            new TokenHasher(self::SECRET)->hash($token),
            'owner',
            $this->at('09:00'),
            null,
            password_hash($password, \PASSWORD_BCRYPT, ['cost' => 5]),
            $alertThreshold,
        );
        $this->store->save($link);

        return [$token, $link];
    }

    private function linksOver(ShareLinkStore $store): ShareLinks
    {
        return new ShareLinks($store, $this->visits, $this->salts(), new TokenHasher(self::SECRET), passwordOptions: ['cost' => 4]);
    }

    private function links(): ShareLinks
    {
        $hierarchy = new readonly class($this->parents) implements Hierarchy {
            /**
             * @param array<string, string> $parents
             */
            public function __construct(private array $parents)
            {
            }

            #[Override]
            public function ancestorsOf(SharedResource $resource): array
            {
                $ancestors = [];
                $key = $resource->type.':'.$resource->id;
                while (isset($this->parents[$key])) {
                    $key = $this->parents[$key];
                    [$type, $id] = explode(':', $key, 2);
                    $ancestors[] = new SharedResource($type, $id);
                }

                return $ancestors;
            }
        };
        $policy = new readonly class($this->disabled) implements SharingPolicy {
            /**
             * @param list<string> $disabled
             */
            public function __construct(private array $disabled)
            {
            }

            #[Override]
            public function allowsSharing(SharedResource $resource): bool
            {
                return !\in_array($resource->type.':'.$resource->id, $this->disabled, true);
            }
        };

        return new ShareLinks($this->store, $this->visits, $this->salts(), new TokenHasher(self::SECRET), $hierarchy, $policy, $this->listener, passwordOptions: ['cost' => 4]);
    }

    private function salts(): DailySalts
    {
        return new class implements DailySalts {
            #[Override]
            public function saltFor(string $day): string
            {
                return 'salt of '.$day;
            }
        };
    }

    private function visitor(string $ipAddress): Visitor
    {
        return new Visitor($ipAddress, 'Mozilla/5.0');
    }

    private function document(string $id): SharedResource
    {
        return new SharedResource('document', $id);
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-15T'.$time.':00Z');
    }
}
