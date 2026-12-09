<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Event\MarkIssued;
use Phil\VerificationMarks\Event\MarkRevoked;
use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\MarkNotFound;
use Phil\VerificationMarks\Exception\NotAllowed;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\VerificationMarks\VerificationMarks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(VerificationMarks::class)]
#[CoversClass(ChallengeNotFound::class)]
#[CoversClass(MarkLimitReached::class)]
#[CoversClass(MarkNotFound::class)]
#[CoversClass(NotAllowed::class)]
#[CoversClass(ProofNotFound::class)]
#[CoversClass(InvalidMark::class)]
final class VerificationMarksTest extends TestCase
{
    private const string PROFILE = 'https://social.example/@ana';

    private const string SITE = 'https://ana.example/';

    private const string PAGE = '<a rel="me" href="https://social.example/@ana">Ana on the network</a>';

    private MockClock $clock;

    private InMemoryVerificationMarksStore $store;

    private RecordingDispatcher $events;

    private VerificationMarks $marks;

    private SubjectRef $ana;

    private SubjectRef $city;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->store = new InMemoryVerificationMarksStore();
        $this->events = new RecordingDispatcher();
        $this->marks = new VerificationMarks($this->store, $this->clock, $this->events, new NamedVerifiers(['ver'], ['organization:city' => ['press']]));
        $this->ana = new SubjectRef('author', 'ana');
        $this->city = new SubjectRef('organization', 'city');
    }

    public function testALinkBackMarksTheSite(): void
    {
        $mark = $this->marks->confirmLink($this->ana, self::PROFILE.'/', self::SITE, self::PAGE);

        self::assertSame(Kind::Link, $mark->kind);
        self::assertSame('https://ana.example', $mark->claim);
        self::assertSame(self::PROFILE, $mark->proof);
        self::assertNull($mark->issuer);
        self::assertSame($this->ana, $mark->subject);
        self::assertEquals($this->clock->now(), $mark->issuedAt);
        self::assertEquals($this->clock->now(), $mark->checkedAt);
        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $mark->id);
        self::assertEquals([new MarkIssued($mark->id, 'author:ana', 'link')], $this->events->events);
        self::assertSame([$mark], $this->marks->marksOf($this->ana));
    }

    public function testConfirmingAStandingSiteRefreshesItsCheck(): void
    {
        $first = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);
        $this->clock->modify('+1 day');
        $again = $this->marks->confirmLink($this->ana, self::PROFILE, 'https://ana.example', self::PAGE);

        self::assertSame($first->id, $again->id);
        self::assertEquals($first->issuedAt, $again->issuedAt);
        self::assertEquals($this->clock->now(), $again->checkedAt);
        self::assertEquals($again, $this->marks->mark($first->id));
        self::assertCount(1, $this->events->events);
    }

    public function testAPageWithoutALinkBackMarksNothing(): void
    {
        try {
            $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, '<a href="https://social.example/@ana">Ana</a>');
            self::fail('A page without a link back marked the site.');
        } catch (ProofNotFound $proofNotFound) {
            self::assertSame('The page holds no rel="me" link back to the profile.', $proofNotFound->getMessage());
        }

        self::assertSame([], $this->marks->historyOf($this->ana));
    }

    public function testTheAddressesOfALinkAreChecked(): void
    {
        try {
            $this->marks->confirmLink($this->ana, 'ftp://social.example/@ana', self::SITE, self::PAGE);
            self::fail('An invalid profile address was taken.');
        } catch (InvalidMark $invalidMark) {
            self::assertSame('The profile address is an absolute http or https address of 2048 bytes at most.', $invalidMark->getMessage());
        }

        $this->expectExceptionObject(InvalidMark::because('The site address is an absolute http or https address of 2048 bytes at most.'));

        $this->marks->confirmLink($this->ana, self::PROFILE, 'ana.example', self::PAGE);
    }

    public function testADomainIsProvenByARecordOrAFile(): void
    {
        $challenge = $this->marks->startDomainProof($this->ana, 'Ana.Example');

        self::assertSame($this->ana, $challenge->subject);
        self::assertSame('ana.example', $challenge->proof->domain);
        self::assertSame('verification-mark', $challenge->proof->name);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $challenge->proof->token);
        self::assertEquals($this->clock->now(), $challenge->startedAt);
        self::assertEquals(new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC')), $challenge->expiresAt);
        self::assertSame($challenge, $this->store->findChallenge($this->ana, 'ana.example'));

        $mark = $this->marks->confirmDomain($this->ana, 'ana.example.', [$challenge->proof->value()]);

        self::assertSame(Kind::Domain, $mark->kind);
        self::assertSame('ana.example', $mark->claim);
        self::assertSame($challenge->proof->token, $mark->proof);
        self::assertNull($mark->issuer);
        self::assertNull($this->store->findChallenge($this->ana, 'ana.example'));
        self::assertEquals([new MarkIssued($mark->id, 'author:ana', 'domain')], $this->events->events);

        $next = $this->marks->startDomainProof($this->ana, 'ana.example');
        self::assertNotSame($challenge->proof->token, $next->proof->token);
        $this->clock->modify('+1 hour');
        $again = $this->marks->confirmDomain($this->ana, 'ana.example', [], $next->proof->value()."\n");
        self::assertSame($mark->id, $again->id);
        self::assertSame($next->proof->token, $again->proof);
        self::assertEquals($this->clock->now(), $again->checkedAt);
    }

    public function testADomainUsesTheConfiguredName(): void
    {
        $marks = new VerificationMarks($this->store, $this->clock, proofName: 'example-site');

        self::assertSame('_example-site.ana.example', $marks->startDomainProof($this->ana, 'ana.example')->proof->recordName());
    }

    public function testAnInvalidNameIsRefused(): void
    {
        $this->expectException(InvalidMark::class);

        new VerificationMarks($this->store, $this->clock, proofName: 'Example');
    }

    public function testADomainWithoutAPendingChallengeIsNotProven(): void
    {
        $this->expectExceptionObject(ChallengeNotFound::for('ana.example'));

        $this->marks->confirmDomain($this->ana, 'ana.example', ['verification-mark=0123456789abcdef0123456789abcdef']);
    }

    public function testAnExpiredChallengeProvesNothing(): void
    {
        $challenge = $this->marks->startDomainProof($this->ana, 'ana.example');
        $this->clock->modify('+7 days');

        try {
            $this->marks->confirmDomain($this->ana, 'ana.example', [$challenge->proof->value()]);
            self::fail('An expired challenge proved the domain.');
        } catch (ChallengeNotFound $challengeNotFound) {
            self::assertSame('No challenge is pending for the domain "ana.example": start one.', $challengeNotFound->getMessage());
        }

        self::assertSame([], $this->marks->historyOf($this->ana));
    }

    public function testAChallengeNotPublishedProvesNothing(): void
    {
        $this->marks->startDomainProof($this->ana, 'ana.example');
        $this->clock->modify('+7 days -1 second');

        try {
            $this->marks->confirmDomain($this->ana, 'ana.example', ['verification-mark=ffffffffffffffffffffffffffffffff'], 'nothing');
            self::fail('A wrong token proved the domain.');
        } catch (ProofNotFound $proofNotFound) {
            self::assertSame('Neither the TXT records nor the file served hold the challenge of the domain.', $proofNotFound->getMessage());
        }

        self::assertNotNull($this->store->findChallenge($this->ana, 'ana.example'));
    }

    public function testAVerifierGrantsAStatementUnderItsName(): void
    {
        $mark = $this->marks->grant('ver', $this->ana, '  Author of the book ');

        self::assertSame(Kind::Granted, $mark->kind);
        self::assertSame('Author of the book', $mark->claim);
        self::assertSame('ver', $mark->issuer);
        self::assertNull($mark->proof);

        $this->clock->modify('+1 day');
        $again = $this->marks->grant('ver', $this->ana, 'Author of the book');
        self::assertSame($mark, $again);
        self::assertCount(1, $this->events->events);
    }

    public function testOnlyATrustedVerifierGrants(): void
    {
        $this->expectExceptionObject(NotAllowed::for('press'));

        $this->marks->grant('press', $this->ana, 'Author of the book');
    }

    public function testAStatementIsCheckedBeforeTheVerifier(): void
    {
        $this->expectException(InvalidMark::class);

        $this->marks->grant('press', $this->ana, 'Verified');
    }

    public function testTheVerifierIsAnIdentifier(): void
    {
        $this->expectException(InvalidMark::class);

        $this->marks->grant('ver@example.org', $this->ana, 'Author of the book');
    }

    public function testASpokespersonRecognizesAMember(): void
    {
        $mark = $this->marks->recognizeMember('press', $this->ana, $this->city);

        self::assertSame(Kind::Membership, $mark->kind);
        self::assertSame('organization:city', $mark->claim);
        self::assertSame('press', $mark->issuer);
        self::assertTrue($this->marks->has($this->ana, Kind::Membership));
    }

    public function testOnlyASpokespersonRecognizes(): void
    {
        $this->expectExceptionObject(NotAllowed::for('ver'));

        $this->marks->recognizeMember('ver', $this->ana, $this->city);
    }

    public function testTheSpokespersonIsAnIdentifier(): void
    {
        $this->expectException(InvalidMark::class);

        $this->marks->recognizeMember('press@example.org', $this->ana, $this->city);
    }

    public function testAnAccountIsDeclaredAutomated(): void
    {
        $bot = new SubjectRef('member', 'bot');
        $own = $this->marks->declareAutomated($bot);
        $byVerifier = $this->marks->declareAutomated($this->ana, 'ver');

        self::assertSame(Kind::Automated, $own->kind);
        self::assertSame('', $own->claim);
        self::assertNull($own->issuer);
        self::assertSame('ver', $byVerifier->issuer);
        self::assertTrue($this->marks->isAutomated($bot));
        self::assertFalse($this->marks->isAutomated($this->city));
        self::assertEquals([$bot, $this->ana], $this->marks->subjectsWith(Kind::Automated));
        self::assertEquals([$this->ana], $this->marks->subjectsWith(Kind::Automated, 1, 1));
    }

    public function testOnlyATrustedMemberDeclaresAnotherAccountAutomated(): void
    {
        $this->expectExceptionObject(NotAllowed::for('press'));

        $this->marks->declareAutomated($this->ana, 'press');
    }

    public function testTheMemberDeclaringIsAnIdentifier(): void
    {
        $this->expectException(InvalidMark::class);

        $this->marks->declareAutomated($this->ana, 'a@b');
    }

    public function testASubjectHoldsFiftyStandingMarks(): void
    {
        for ($i = 1; $i < VerificationMarks::MAX_STANDING_MARKS; ++$i) {
            $this->marks->grant('ver', $this->ana, 'Statement '.$i);
        }

        $last = $this->marks->grant('ver', $this->ana, 'Statement 50');
        $this->marks->grant('ver', $this->ana, 'Statement 50');

        try {
            $this->marks->grant('ver', $this->ana, 'Statement 51');
            self::fail('A fifty-first mark was given.');
        } catch (MarkLimitReached $markLimitReached) {
            self::assertSame('The subject "author:ana" holds 50 standing marks already, the most it may.', $markLimitReached->getMessage());
        }

        $this->marks->revoke($last->id, 'Too many.');
        self::assertSame('Statement 51', $this->marks->grant('ver', $this->ana, 'Statement 51')->claim);
    }

    public function testTheApplicationRevokesAMarkWithATrace(): void
    {
        $mark = $this->marks->grant('ver', $this->ana, 'Author of the book');
        $this->clock->modify('+1 day');
        $revoked = $this->marks->revoke($mark->id, ' Not the author. ');

        self::assertFalse($revoked->isStanding());
        self::assertEquals($this->clock->now(), $revoked->revokedAt);
        self::assertNull($revoked->revokedBy);
        self::assertSame('Not the author.', $revoked->revocationReason);
        self::assertSame([], $this->marks->marksOf($this->ana));
        self::assertEquals([$revoked], $this->marks->historyOf($this->ana));
        self::assertEquals($revoked, $this->marks->mark($mark->id));
        self::assertEquals(new MarkRevoked($mark->id, 'author:ana', 'granted'), $this->events->events[1]);
        self::assertFalse($this->marks->has($this->ana, Kind::Granted));

        $this->expectExceptionObject(MarkNotFound::for($mark->id));

        $this->marks->revoke($mark->id, 'Again.');
    }

    public function testTheIssuerAVerifierOrASpokespersonRevokes(): void
    {
        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');
        $recognized = $this->marks->recognizeMember('press', $this->ana, $this->city);
        $link = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);
        $marks = new VerificationMarks($this->store, $this->clock, null, new NamedVerifiers(['ver', 'boss'], ['organization:city' => ['press', 'mayor']]));

        self::assertSame('ver', $marks->revoke($granted->id, 'Mistake.', 'ver')->revokedBy);
        self::assertSame('mayor', $marks->revoke($recognized->id, 'Left the city.', 'mayor')->revokedBy);
        self::assertSame('boss', $marks->revoke($link->id, 'Impersonation.', 'boss')->revokedBy);
    }

    public function testTheIssuerRevokesEvenWhenThePolicyNoLongerTrustsIt(): void
    {
        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');
        $recognized = $this->marks->recognizeMember('press', $this->ana, $this->city);
        $marks = new VerificationMarks($this->store, $this->clock);

        self::assertSame('ver', $marks->revoke($granted->id, 'Mistake.', 'ver')->revokedBy);
        self::assertSame('press', $marks->revoke($recognized->id, 'Mistake.', 'press')->revokedBy);
    }

    public function testTheStandingMarksAreAListAfterARevocation(): void
    {
        $first = $this->marks->grant('ver', $this->ana, 'Author of the book');
        $second = $this->marks->grant('ver', $this->ana, 'Editor of the review');
        $this->marks->revoke($first->id, 'Mistake.');

        self::assertSame([$second], $this->marks->marksOf($this->ana));
    }

    public function testAReadGivesAHundredByDefault(): void
    {
        for ($i = 1; $i <= 101; ++$i) {
            $subject = new SubjectRef('member', 'bot-'.$i);
            $this->marks->declareAutomated($subject);
            $this->marks->confirmLink($subject, self::PROFILE, self::SITE, self::PAGE);
        }

        self::assertCount(100, $this->marks->subjectsWith(Kind::Automated));
        self::assertCount(100, $this->marks->dueForRecheck(new DateTimeImmutable('2026-12-06 00:00:00', new DateTimeZone('UTC'))));
    }

    public function testAMemberWithoutRightsRevokesNothing(): void
    {
        $recognized = $this->marks->recognizeMember('press', $this->ana, $this->city);

        try {
            $this->marks->revoke($recognized->id, 'Mistake.', 'ver');
            self::fail('A verifier revoked a membership.');
        } catch (NotAllowed $notAllowed) {
            self::assertSame('The member "ver" may not do this.', $notAllowed->getMessage());
        }

        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');

        $this->expectExceptionObject(NotAllowed::for('press'));

        $this->marks->revoke($granted->id, 'Mistake.', 'press');
    }

    public function testTheReasonAndTheRevokerAreChecked(): void
    {
        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');

        try {
            $this->marks->revoke($granted->id, '');
            self::fail('An empty reason was taken.');
        } catch (InvalidMark $invalidMark) {
            self::assertSame('A reason is one line of 1 to 200 printable characters.', $invalidMark->getMessage());
        }

        $this->expectException(InvalidMark::class);

        $this->marks->revoke($granted->id, 'Mistake.', 'ver@example.org');
    }

    public function testAnUnknownMarkIsNotFound(): void
    {
        try {
            $this->marks->mark('01JEXAMPKE0000000000000000');
            self::fail('An unknown mark was found.');
        } catch (MarkNotFound $markNotFound) {
            self::assertSame('There is no standing mark "01JEXAMPKE0000000000000000" here.', $markNotFound->getMessage());
        }

        $this->expectException(InvalidMark::class);

        $this->marks->mark('not a mark');
    }

    public function testALinkStillThereIsRefreshed(): void
    {
        $mark = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);
        $this->clock->modify('+30 days');
        $rechecked = $this->marks->recheckLink($mark->id, self::PAGE);

        self::assertTrue($rechecked->isStanding());
        self::assertEquals($this->clock->now(), $rechecked->checkedAt);
        self::assertSame(self::PROFILE, $rechecked->proof);
        self::assertEquals($rechecked, $this->marks->mark($mark->id));
    }

    public function testALinkLostIsRevokedByTheLibrary(): void
    {
        $mark = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);
        $revoked = $this->marks->recheckLink($mark->id, '<p>Moved away.</p>');

        self::assertFalse($revoked->isStanding());
        self::assertNull($revoked->revokedBy);
        self::assertSame(VerificationMarks::LINK_LOST, $revoked->revocationReason);
        self::assertEquals(new MarkRevoked($mark->id, 'author:ana', 'link'), $this->events->events[1]);
    }

    public function testOnlyALinkIsRecheckedAsALink(): void
    {
        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');

        $this->expectExceptionObject(MarkNotFound::for($granted->id));

        $this->marks->recheckLink($granted->id, self::PAGE);
    }

    public function testADomainStillProvenIsRefreshed(): void
    {
        $challenge = $this->marks->startDomainProof($this->ana, 'ana.example');
        $mark = $this->marks->confirmDomain($this->ana, 'ana.example', [$challenge->proof->value()]);
        $this->clock->modify('+30 days');

        self::assertEquals($challenge->proof, $this->marks->domainProofOf($mark->id));

        $rechecked = $this->marks->recheckDomain($mark->id, [], $challenge->proof->value());
        self::assertTrue($rechecked->isStanding());
        self::assertEquals($this->clock->now(), $rechecked->checkedAt);
        self::assertSame($challenge->proof->token, $rechecked->proof);
    }

    public function testADomainLostIsRevokedByTheLibrary(): void
    {
        $challenge = $this->marks->startDomainProof($this->ana, 'ana.example');
        $mark = $this->marks->confirmDomain($this->ana, 'ana.example', [$challenge->proof->value()]);
        $revoked = $this->marks->recheckDomain($mark->id, ['v=spf1 -all']);

        self::assertFalse($revoked->isStanding());
        self::assertSame(VerificationMarks::DOMAIN_LOST, $revoked->revocationReason);
    }

    public function testOnlyADomainIsRecheckedAsADomain(): void
    {
        $link = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);

        try {
            $this->marks->domainProofOf($link->id);
            self::fail('A link gave a domain proof.');
        } catch (MarkNotFound) {
        }

        $this->expectException(MarkNotFound::class);

        $this->marks->recheckDomain($link->id, []);
    }

    public function testTheMarksDueForARecheck(): void
    {
        $link = $this->marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE);
        $this->clock->modify('+1 day');
        $this->marks->grant('ver', $this->ana, 'Author of the book');

        self::assertEquals([$link], $this->marks->dueForRecheck(new DateTimeImmutable('2026-12-06 00:00:00', new DateTimeZone('UTC'))));
        self::assertSame([], $this->marks->dueForRecheck(new DateTimeImmutable('2026-12-05 10:00:00', new DateTimeZone('UTC')), 1000));
        self::assertCount(1, $this->marks->dueForRecheck(new DateTimeImmutable('2026-12-07'), 1));
    }

    public function testALimitIsOneToAThousand(): void
    {
        foreach ([0, 1001] as $limit) {
            try {
                $this->marks->subjectsWith(Kind::Automated, $limit);
                self::fail('A limit out of its bounds was taken.');
            } catch (InvalidMark $exception) {
                self::assertSame('A limit is 1 to 1000.', $exception->getMessage());
            }
        }

        self::assertSame([], $this->marks->subjectsWith(Kind::Automated, 1000));

        $this->expectException(InvalidMark::class);

        $this->marks->dueForRecheck(new DateTimeImmutable(), 0);
    }

    public function testAnOffsetIsZeroOrMore(): void
    {
        self::assertSame([], $this->marks->subjectsWith(Kind::Automated, 10, 0));

        $this->expectExceptionObject(InvalidMark::because('An offset is 0 or more.'));

        $this->marks->subjectsWith(Kind::Automated, 10, -1);
    }

    public function testAMembersDataIsExportedAndForgotten(): void
    {
        $granted = $this->marks->grant('ver', $this->ana, 'Author of the book');
        $this->marks->declareAutomated(new SubjectRef('member', 'bot'));
        $revoked = $this->marks->revoke($this->marks->recognizeMember('press', $this->ana, $this->city)->id, 'Left.', 'press');

        self::assertEquals([$granted], $this->marks->exportOf('ver'));
        self::assertEquals([$revoked], $this->marks->exportOf('press'));

        $this->marks->forgetMember('ver');
        self::assertSame([], $this->marks->exportOf('ver'));
        self::assertNull($this->marks->mark($granted->id)->issuer);
        self::assertTrue($this->marks->mark($granted->id)->isStanding());

        $this->expectException(InvalidMark::class);

        $this->marks->exportOf('ver@example.org');
    }

    public function testForgettingAMemberChecksItsIdentifier(): void
    {
        $this->expectException(InvalidMark::class);

        $this->marks->forgetMember('');
    }

    public function testASubjectDeletedTakesItsMarks(): void
    {
        $this->marks->grant('ver', $this->ana, 'Author of the book');
        $this->marks->startDomainProof($this->ana, 'ana.example');

        $kept = $this->marks->grant('ver', $this->city, 'City hall');

        $this->marks->forgetSubject($this->ana);

        self::assertSame([], $this->marks->historyOf($this->ana));
        self::assertNull($this->store->findChallenge($this->ana, 'ana.example'));
        self::assertSame([$kept], $this->marks->marksOf($this->city));
    }

    public function testWithoutAPolicyNobodyGrantsAndNoEventIsNeeded(): void
    {
        $marks = new VerificationMarks($this->store, $this->clock);

        self::assertSame(Kind::Link, $marks->confirmLink($this->ana, self::PROFILE, self::SITE, self::PAGE)->kind);
        self::assertSame(DomainProof::DEFAULT_NAME, $marks->startDomainProof($this->ana, 'ana.example')->proof->name);

        $this->expectException(NotAllowed::class);

        $marks->grant('ver', $this->ana, 'Author of the book');
    }
}
