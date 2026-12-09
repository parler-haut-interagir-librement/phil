<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use DateTimeImmutable;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryVerificationMarksStore::class)]
final class InMemoryVerificationMarksStoreTest extends TestCase
{
    private InMemoryVerificationMarksStore $store;

    private SubjectRef $ana;

    private SubjectRef $bot;

    protected function setUp(): void
    {
        $this->store = new InMemoryVerificationMarksStore();
        $this->ana = new SubjectRef('member', 'ana');
        $this->bot = new SubjectRef('member', 'bot');
    }

    public function testAMarkIsFoundAndReplaced(): void
    {
        $mark = $this->mark('01', $this->ana, Kind::Granted, 'Author');
        $this->store->save($mark);

        self::assertSame($mark, $this->store->find('01'));
        self::assertNull($this->store->find('02'));

        $revoked = $mark->revoked(new DateTimeImmutable('2026-12-05'), null, 'Gone.');
        $this->store->save($revoked);
        self::assertSame([$revoked], $this->store->marksOf($this->ana));
    }

    public function testTheMarksOfASubjectKeepTheirOrder(): void
    {
        $this->store->save($first = $this->mark('01', $this->ana, Kind::Granted, 'Author'));
        $this->store->save($this->mark('02', $this->bot, Kind::Automated, ''));
        $this->store->save($third = $this->mark('03', $this->ana, Kind::Link, 'https://ana.example'));

        self::assertSame([$first, $third], $this->store->marksOf($this->ana));
        self::assertSame(2, $this->store->countStanding($this->ana));
    }

    public function testOnlyAStandingMarkOfTheSameKindAndClaimIsFound(): void
    {
        $this->store->save($this->mark('01', $this->ana, Kind::Granted, 'Author')->revoked(new DateTimeImmutable('2026-12-05'), null, 'Gone.'));
        $this->store->save($this->mark('02', $this->ana, Kind::Granted, 'Editor'));
        $this->store->save($this->mark('03', $this->ana, Kind::Link, 'Author'));
        $this->store->save($standing = $this->mark('04', $this->ana, Kind::Granted, 'Author'));

        self::assertSame($standing, $this->store->findStanding($this->ana, Kind::Granted, 'Author'));
        self::assertNull($this->store->findStanding($this->bot, Kind::Granted, 'Author'));
        self::assertNull($this->store->findStanding($this->ana, Kind::Automated, 'Author'));
        self::assertSame(3, $this->store->countStanding($this->ana));
    }

    public function testTheSubjectsOfAKindAreGivenOncePageByPage(): void
    {
        $carl = new SubjectRef('member', 'carl');
        $this->store->save($this->mark('01', $this->bot, Kind::Automated, ''));
        $this->store->save($this->mark('02', $this->ana, Kind::Granted, 'Author'));
        $this->store->save($this->mark('03', $this->ana, Kind::Automated, '')->revoked(new DateTimeImmutable('2026-12-05'), null, 'Gone.'));
        $this->store->save($this->mark('04', $carl, Kind::Granted, 'Editor'));
        $this->store->save($this->mark('05', $carl, Kind::Automated, ''));
        $this->store->save($this->mark('06', $this->bot, Kind::Granted, 'Robot of the city'));

        self::assertEquals([$this->ana, $carl, $this->bot], $this->store->subjectsWith(Kind::Granted, 10, 0));
        self::assertEquals([$carl], $this->store->subjectsWith(Kind::Granted, 1, 1));
        self::assertEquals([$this->bot, $carl], $this->store->subjectsWith(Kind::Automated, 10, 0));
    }

    public function testTheProvenMarksDueAreTheOldestFirst(): void
    {
        $this->store->save($newer = $this->mark('01', $this->ana, Kind::Link, 'https://ana.example', '2026-12-03'));
        $this->store->save($older = $this->mark('02', $this->ana, Kind::Domain, 'ana.example', '2026-12-02'));
        $this->store->save($this->mark('03', $this->ana, Kind::Granted, 'Author', '2026-12-01'));
        $this->store->save($this->mark('04', $this->bot, Kind::Link, 'https://bot.example', '2026-12-01')->revoked(new DateTimeImmutable('2026-12-05'), null, 'Gone.'));
        $this->store->save($this->mark('05', $this->bot, Kind::Link, 'https://bot.example', '2026-12-04'));

        self::assertSame([$older, $newer], $this->store->provenCheckedBefore(new DateTimeImmutable('2026-12-04'), 10));
        self::assertSame([$older], $this->store->provenCheckedBefore(new DateTimeImmutable('2026-12-04'), 1));
    }

    public function testAChallengeIsKeptPerSubjectAndDomain(): void
    {
        $challenge = $this->challenge($this->ana, 'ana.example');
        $this->store->saveChallenge($challenge);
        $this->store->saveChallenge($other = $this->challenge($this->ana, 'blog.ana.example'));

        self::assertSame($challenge, $this->store->findChallenge($this->ana, 'ana.example'));
        self::assertNull($this->store->findChallenge($this->bot, 'ana.example'));

        $this->store->deleteChallenge($this->ana, 'ana.example');
        self::assertNull($this->store->findChallenge($this->ana, 'ana.example'));
        self::assertSame($other, $this->store->findChallenge($this->ana, 'blog.ana.example'));
    }

    public function testTheMarksInvolvingAMemberAndForgettingThem(): void
    {
        $this->store->save($issued = $this->mark('01', $this->ana, Kind::Granted, 'Author', issuer: 'ver'));
        $this->store->save($revoked = $this->mark('02', $this->bot, Kind::Automated, '')->revoked(new DateTimeImmutable('2026-12-05'), 'ver', 'Gone.'));
        $this->store->save($this->mark('03', $this->bot, Kind::Granted, 'Robot', issuer: 'other'));

        self::assertSame([$issued, $revoked], $this->store->marksInvolving('ver'));

        $this->store->forgetMember('ver');
        self::assertSame([], $this->store->marksInvolving('ver'));
        self::assertNull($this->store->find('01')?->issuer);
        self::assertNull($this->store->find('02')?->revokedBy);
        self::assertSame('other', $this->store->find('03')?->issuer);
    }

    public function testForgettingASubjectRemovesItsMarksAndChallenges(): void
    {
        $this->store->save($this->mark('01', $this->ana, Kind::Granted, 'Author'));
        $this->store->save($kept = $this->mark('02', $this->bot, Kind::Automated, ''));
        $this->store->saveChallenge($this->challenge($this->ana, 'ana.example'));
        $this->store->saveChallenge($botChallenge = $this->challenge($this->bot, 'bot.example'));

        $this->store->forgetSubject($this->ana);

        self::assertSame([], $this->store->marksOf($this->ana));
        self::assertNull($this->store->findChallenge($this->ana, 'ana.example'));
        self::assertSame([$kept], $this->store->marksOf($this->bot));
        self::assertSame($botChallenge, $this->store->findChallenge($this->bot, 'bot.example'));
    }

    private function mark(string $id, SubjectRef $subject, Kind $kind, string $claim, string $checked = '2026-12-01', ?string $issuer = null): Mark
    {
        return new Mark($id, $subject, $kind, $claim, $issuer, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable($checked));
    }

    private function challenge(SubjectRef $subject, string $domain): DomainChallenge
    {
        return new DomainChallenge($subject, new DomainProof('verification-mark', $domain, str_repeat('ab', 16)), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-08'));
    }
}
