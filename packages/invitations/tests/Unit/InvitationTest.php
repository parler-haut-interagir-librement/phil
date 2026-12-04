<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use DateTimeImmutable;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Grant;
use Phil\Invitations\Invitation;
use Phil\Invitations\InvitationKind;
use Phil\Invitations\InvitationStatus;
use Phil\Invitations\Tests\Unit\Fixture\Invitations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Invitation::class)]
#[CoversClass(InvitationStatus::class)]
final class InvitationTest extends TestCase
{
    /**
     * @return iterable<string, array{Invitation, string, InvitationStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'pending' => [Invitations::make(), '2026-12-08 09:59:59', InvitationStatus::Pending];
        yield 'expired at the very second' => [Invitations::make(), '2026-12-08 10:00:00', InvitationStatus::Expired];
        yield 'accepted beats expired' => [Invitations::make(uses: 1), '2026-12-09', InvitationStatus::Accepted];
        yield 'declined beats accepted' => [Invitations::make(uses: 1, declined: '2026-12-02'), '2026-12-03', InvitationStatus::Declined];
        yield 'revoked beats declined' => [Invitations::make(revoked: '2026-12-02', declined: '2026-12-02'), '2026-12-03', InvitationStatus::Revoked];
        yield 'shared with uses left' => [Invitations::make(kind: InvitationKind::Shared, maxUses: 3, uses: 2), '2026-12-02', InvitationStatus::Pending];
        yield 'shared full' => [Invitations::make(kind: InvitationKind::Shared, maxUses: 3, uses: 3), '2026-12-02', InvitationStatus::Full];
        yield 'full beats expired' => [Invitations::make(kind: InvitationKind::Shared, maxUses: 3, uses: 3), '2026-12-10', InvitationStatus::Full];
    }

    public function testTheDefaultsAreOneUseUsedNeverAndNeverSentAgain(): void
    {
        $invitation = new Invitation(
            '0123456789abcdef0123456789abcdef',
            InvitationKind::Personal,
            'course:intro',
            'member-1',
            new Grant(),
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-08'),
            Invitations::HASH,
        );

        self::assertSame(1, $invitation->maxUses);
        self::assertSame(0, $invitation->uses);
        self::assertSame(0, $invitation->resends);
        self::assertSame([], $invitation->allowedDomains);
    }

    #[DataProvider('statuses')]
    public function testTheStatusAtAMoment(Invitation $invitation, string $now, InvitationStatus $status): void
    {
        self::assertSame($status, $invitation->statusAt(new DateTimeImmutable($now)));
        self::assertSame(InvitationStatus::Pending === $status, $status->isOpen());
    }

    public function testTheDomainsAreNormalizedAndKeptOnce(): void
    {
        $invitation = Invitations::make(kind: InvitationKind::Shared, maxUses: 5, allowedDomains: ['Example.org', 'example.org', 'BÜCHER.example']);

        self::assertSame(['example.org', 'xn--bcher-kva.example'], $invitation->allowedDomains);
        self::assertTrue($invitation->allowsDomain('example.org'));
        self::assertFalse($invitation->allowsDomain('other.example'));
        self::assertTrue(Invitations::make(kind: InvitationKind::Shared, maxUses: 5)->allowsDomain('any.example'));
    }

    public function testTheBoundsAreInclusive(): void
    {
        $invitation = Invitations::make(kind: InvitationKind::Shared, maxUses: Invitation::MAX_USES, allowedDomains: array_map(static fn (int $i): string => 'd'.$i.'.example', range(1, 16)), uses: Invitation::MAX_USES);

        self::assertSame(10_000, $invitation->uses);
        self::assertCount(16, $invitation->allowedDomains);
        self::assertSame(0, Invitations::make(resends: 0)->resends);
    }

    /**
     * @return iterable<string, array{callable(): Invitation, string}>
     */
    public static function refused(): iterable
    {
        yield 'bad identifier' => [static fn (): Invitation => Invitations::make(id: 'x'), 'An invitation identifier'];
        yield 'bad scope' => [static fn (): Invitation => Invitations::make(scope: ''), 'A scope is'];
        yield 'bad inviter' => [static fn (): Invitation => Invitations::make(inviter: 'a@b.example'), 'A member is'];
        yield 'expires when created' => [static fn (): Invitation => Invitations::make(expires: '2026-12-01 10:00:00'), 'expires after it is created'];
        yield 'personal without hash' => [static fn (): Invitation => Invitations::make(addressHash: null), 'A personal invitation holds'];
        yield 'personal with two uses' => [static fn (): Invitation => Invitations::make(maxUses: 2), 'A personal invitation holds'];
        yield 'personal with a domain' => [static fn (): Invitation => Invitations::make(allowedDomains: ['example.org']), 'A personal invitation holds'];
        yield 'shared with a hash' => [static fn (): Invitation => Invitations::make(kind: InvitationKind::Shared, addressHash: 'h', maxUses: 2), 'A shared invitation holds no address.'];
        yield 'no use' => [static fn (): Invitation => Invitations::make(kind: InvitationKind::Shared, maxUses: 0), 'is used 1 to 10000 times'];
        yield 'too many uses' => [static fn (): Invitation => Invitations::make(kind: InvitationKind::Shared, maxUses: 10_001), 'is used 1 to 10000 times'];
        yield 'negative uses' => [static fn (): Invitation => Invitations::make(uses: -1), 'from zero up to its number of uses'];
        yield 'uses over the limit' => [static fn (): Invitation => Invitations::make(uses: 2), 'from zero up to its number of uses'];
        yield 'negative resends' => [static fn (): Invitation => Invitations::make(resends: -1), 'from zero up to its number of uses'];
        yield 'seventeen domains' => [static fn (): Invitation => Invitations::make(kind: InvitationKind::Shared, maxUses: 2, allowedDomains: array_map(static fn (int $i): string => 'd'.$i.'.example', range(1, 17))), 'allows 16 domains at the most'];
        yield 'bad domain' => [static fn (): Invitation => Invitations::make(kind: InvitationKind::Shared, maxUses: 2, allowedDomains: ['localhost']), 'is not a domain name'];
    }

    /**
     * @param callable(): Invitation $make
     */
    #[DataProvider('refused')]
    public function testAnInvitationIsRefused(callable $make, string $message): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains($message);

        $make();
    }
}
