<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId as ConsentMember;
use Phil\GuardianConsent\Memory\InMemoryMinorStore;
use Phil\GuardianConsent\Memory\InMemoryProofStore;
use Phil\GuardianConsent\Memory\InMemoryRequestStore;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsent\TokenHasher;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Infrastructure\Participation\AdultsOnlyParticipation;
use Phil\MatchmakingBundle\Infrastructure\Participation\GuardianConsentParticipation;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GuardianConsentParticipation::class)]
#[CoversClass(AdultsOnlyParticipation::class)]
final class ParticipationTest extends TestCase
{
    public function testAMinorTakesPartOnceAGuardianConsentedToTheFeature(): void
    {
        $clock = new MockClock('2026-12-09T12:00:00Z');
        $notifier = new class implements Notifier {
            public string $token = '';

            public function sendConfirmation(ConsentRequest $request, ConfirmationToken $token): void
            {
                $this->token = $token->toString();
            }

            public function sendHandoverNotice(ConsentMember $member): bool
            {
                return true;
            }
        };
        $consent = new GuardianConsent(new InMemoryMinorStore(), new InMemoryRequestStore(), new InMemoryProofStore(), $notifier, new TokenHasher('a key of thirty-two bytes, or so'), $clock);
        $matchmaking = new Feature('matchmaking');
        $participation = new GuardianConsentParticipation($consent, $matchmaking);
        $consent->register(new ConsentMember('kid'), CalendarDate::fromString('2015-05-02'));
        $consent->register(new ConsentMember('ann'), CalendarDate::fromString('1990-05-02'));

        self::assertTrue($participation->allows(MemberId::of('ann')));
        self::assertFalse($participation->allows(MemberId::of('kid')));

        $consent->request(new ConsentMember('kid'), new Guardian(new GuardianId('parent'), 'parent@example.org'), [$matchmaking, new Feature('messages')], new NoticeVersion('2026-12'));
        $consent->decide($notifier->token, [new Feature('messages')]);

        self::assertFalse($participation->allows(MemberId::of('kid')), 'A consent to another feature does not count.');

        // A request of the same second as the refusal could not be answered.
        $clock->modify('+1 second');
        $consent->request(new ConsentMember('kid'), new Guardian(new GuardianId('parent'), 'parent@example.org'), [$matchmaking], new NoticeVersion('2026-12'));
        $consent->decide($notifier->token, [$matchmaking]);

        self::assertTrue($participation->allows(MemberId::of('kid')));
    }

    public function testOnASiteForAdultsOnlyAMemberOfKnownAgeAtLeastTheAdultAgeTakesPart(): void
    {
        $members = new Members();
        $members->ages = ['ann' => 18, 'kid' => 17];

        $participation = new AdultsOnlyParticipation($members, 18, new MockClock());

        self::assertTrue($participation->allows(MemberId::of('ann')));
        self::assertFalse($participation->allows(MemberId::of('kid')));
        self::assertFalse($participation->allows(MemberId::of('unknown')));
    }
}
