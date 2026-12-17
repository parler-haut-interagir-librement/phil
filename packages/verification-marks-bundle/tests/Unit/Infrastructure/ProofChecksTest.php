<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;
use Phil\VerificationMarksBundle\Application\RecheckReport;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Phil\VerificationMarksBundle\Infrastructure\Proof\SafeProofReader;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProofChecks::class)]
#[CoversClass(SafeProofReader::class)]
#[CoversClass(RecheckReport::class)]
#[CoversClass(ProofUnreachable::class)]
final class ProofChecksTest extends TestCase
{
    private const string SITE = 'https://site.example.net/about';

    private const string RECORD = '_verification-mark.example.org';

    private const string FILE = 'https://example.org/.well-known/verification-mark.txt';

    private Site $site;

    #[Override]
    protected function setUp(): void
    {
        $this->site = new Site();
    }

    public function testALinkBackConfirmsTheSite(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('ada'));

        $mark = $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);

        self::assertSame(Kind::Link, $mark->kind);
        self::assertSame(self::SITE, $mark->claim);
        self::assertSame(Site::PROFILE.'ada', $mark->proof);
        self::assertSame(['GET '.self::SITE], $this->site->web->asked);
    }

    public function testAPageWithoutTheLinkConfirmsNothing(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('bob'));

        $this->expectException(ProofNotFound::class);

        $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);
    }

    public function testAnErrorPageHoldsNoLink(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('ada'), 500);

        $this->expectException(ProofNotFound::class);

        $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);
    }

    public function testAPageOfAnotherMediaTypeIsNotRead(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('ada'), 200, 'text/plain');

        $this->expectException(ProofNotFound::class);

        $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);
    }

    public function testASiteDownIsUnreachable(): void
    {
        $this->site->web->down(self::SITE);

        try {
            $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);
            self::fail('A site down confirmed a link.');
        } catch (ProofUnreachable $proofUnreachable) {
            self::assertSame('The address "'.self::SITE.'" could not be read.', $proofUnreachable->getMessage());
            self::assertNotNull($proofUnreachable->getPrevious());
        }
    }

    public function testAPrivateAddressIsNeverFetched(): void
    {
        $this->expectException(ProofUnreachable::class);

        try {
            $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', 'http://127.0.0.1/me');
        } finally {
            self::assertSame([], $this->site->web->asked);
        }
    }

    public function testAnAddressThatIsNoneIsRefusedBeforeAnyRead(): void
    {
        $this->expectException(InvalidMark::class);

        try {
            $this->site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', 'ftp://site.example.net/');
        } finally {
            self::assertSame([], $this->site->web->asked);
        }
    }

    public function testAProfileThatIsNoAddressIsRefusedBeforeAnyRead(): void
    {
        $this->expectException(InvalidMark::class);

        try {
            $this->site->checks->confirmLink(Site::member('ada'), 'not an address', self::SITE);
        } finally {
            self::assertSame([], $this->site->web->asked);
        }
    }

    public function testTheTxtRecordProvesTheDomain(): void
    {
        $challenge = $this->start();
        $this->site->dns->set(self::RECORD, ['v=spf1 -all', $challenge->proof->value()]);

        $mark = $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');

        self::assertSame(Kind::Domain, $mark->kind);
        self::assertSame('example.org', $mark->claim);
        self::assertSame([self::RECORD], $this->site->dns->asked);
        self::assertSame([], $this->site->web->asked, 'The file is not fetched when the record holds the value.');
        self::assertNull($this->site->checks->pendingChallenge(Site::member('ada'), 'example.org'));
    }

    public function testTheFileProvesTheDomain(): void
    {
        $challenge = $this->start();
        $this->site->web->answer(self::FILE, "# proofs\n".$challenge->proof->value()."\n", 200, 'application/octet-stream');

        self::assertSame('example.org', $this->site->checks->confirmDomain(Site::member('ada'), 'EXAMPLE.org')->claim);
    }

    public function testTheFileFoundWhileTheDnsFailsProvesTheDomain(): void
    {
        $challenge = $this->start();
        $this->site->dns->fail(self::RECORD);
        $this->site->web->answer(self::FILE, $challenge->proof->value(), 200, 'text/plain');

        self::assertSame('example.org', $this->site->checks->confirmDomain(Site::member('ada'), 'example.org')->claim);
    }

    public function testTheRecordFoundWhileTheFileIsDownProvesTheDomain(): void
    {
        $challenge = $this->start();
        $this->site->dns->set(self::RECORD, [$challenge->proof->value()]);
        $this->site->web->down(self::FILE);

        self::assertSame('example.org', $this->site->checks->confirmDomain(Site::member('ada'), 'example.org')->claim);
    }

    public function testAFileWithAnErrorStatusHoldsNoProof(): void
    {
        $challenge = $this->start();
        $this->site->web->answer(self::FILE, $challenge->proof->value(), 403, 'text/plain');

        $this->expectException(ProofNotFound::class);

        $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }

    public function testNeitherHoldingTheValueProvesNothing(): void
    {
        $this->start();
        $this->site->dns->set(self::RECORD, ['verification-mark=00000000000000000000000000000000']);

        $this->expectException(ProofNotFound::class);

        $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }

    public function testADnsFailureWithoutTheFileIsUnreachable(): void
    {
        $this->start();
        $this->site->dns->fail(self::RECORD);

        $this->expectException(ProofUnreachable::class);
        $this->expectExceptionMessageIsOrContains('Neither the TXT records nor the file of "example.org" could be read.');

        $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }

    public function testAFileDownWithoutTheRecordIsUnreachable(): void
    {
        $this->start();
        $this->site->web->down(self::FILE);

        $this->expectException(ProofUnreachable::class);

        $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }

    public function testWithoutAChallengeNothingIsRead(): void
    {
        $this->expectException(ChallengeNotFound::class);

        try {
            $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
        } finally {
            self::assertSame([], $this->site->dns->asked);
            self::assertSame([], $this->site->web->asked);
        }
    }

    public function testAnExpiredChallengeIsNoLongerPending(): void
    {
        $this->start();
        $this->site->clock->modify('+7 days');

        self::assertNull($this->site->checks->pendingChallenge(Site::member('ada'), 'example.org'));

        $this->expectException(ChallengeNotFound::class);

        $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }

    public function testAChallengeIsPendingUntilItsLastSecond(): void
    {
        $challenge = $this->start();
        $this->site->clock->modify('+7 days -1 second');

        self::assertSame($challenge->proof->token, $this->site->checks->pendingChallenge(Site::member('ada'), 'example.org')?->proof->token);
        self::assertNull($this->site->checks->pendingChallenge(Site::member('bob'), 'example.org'));
    }

    public function testNothingIsDueBeforeThePeriod(): void
    {
        $this->linked();
        $this->site->clock->modify('+30 days');

        self::assertEquals(new RecheckReport(), $this->site->checks->recheckDue());
        self::assertSame(['GET '.self::SITE], $this->site->web->asked);
    }

    public function testALinkStillThereIsConfirmed(): void
    {
        $mark = $this->linked();
        $this->site->clock->modify('+30 days +1 second');

        $report = $this->site->checks->recheckDue();

        self::assertEquals(new RecheckReport(1), $report);
        self::assertSame(1, $report->total());
        self::assertSame(7, new RecheckReport(1, 2, 4)->total());
        self::assertEquals($this->site->clock->now(), $this->site->marks->mark($mark->id)->checkedAt);
    }

    public function testALinkLostIsRevoked(): void
    {
        $mark = $this->linked();
        $this->site->web->answer(self::SITE, '<p>Gone</p>');
        $this->site->clock->modify('+31 days');

        self::assertEquals(new RecheckReport(revoked: 1), $this->site->checks->recheckDue());
        self::assertSame(VerificationMarks::LINK_LOST, $this->site->marks->mark($mark->id)->revocationReason);
    }

    public function testASiteDownWithinTheGraceKeepsItsMark(): void
    {
        $mark = $this->linked();
        $this->site->web->down(self::SITE);
        $this->site->clock->modify('+44 days');

        self::assertEquals(new RecheckReport(unreachable: 1), $this->site->checks->recheckDue());
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testASiteDownPastTheGraceLosesItsMark(): void
    {
        $mark = $this->linked();
        $this->site->web->down(self::SITE);
        $this->site->clock->modify('+44 days +1 second');

        self::assertEquals(new RecheckReport(revoked: 1), $this->site->checks->recheckDue());
        self::assertSame(VerificationMarks::LINK_LOST, $this->site->marks->mark($mark->id)->revocationReason);
    }

    public function testADomainStillProvenIsConfirmed(): void
    {
        $this->proven();
        $this->site->web->down(self::FILE);
        $this->site->clock->modify('+60 days');

        self::assertEquals(new RecheckReport(1), $this->site->checks->recheckDue());
    }

    public function testADomainLostIsRevoked(): void
    {
        $mark = $this->proven();
        $this->site->dns->set(self::RECORD, []);
        $this->site->clock->modify('+31 days');

        self::assertEquals(new RecheckReport(revoked: 1), $this->site->checks->recheckDue());
        self::assertSame(VerificationMarks::DOMAIN_LOST, $this->site->marks->mark($mark->id)->revocationReason);
    }

    public function testADomainUnreadableWithinTheGraceKeepsItsMark(): void
    {
        $mark = $this->proven();
        $this->site->dns->fail(self::RECORD);
        $this->site->clock->modify('+31 days');

        self::assertEquals(new RecheckReport(unreachable: 1), $this->site->checks->recheckDue());
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testADomainUnreadablePastTheGraceLosesItsMark(): void
    {
        $mark = $this->proven();
        $this->site->dns->fail(self::RECORD);
        $this->site->web->down(self::FILE);
        $this->site->clock->modify('+45 days');

        self::assertEquals(new RecheckReport(revoked: 1), $this->site->checks->recheckDue());
        self::assertFalse($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testARoundRemovesTheExpiredChallengesOfAStoreThatCan(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (VerificationMarksTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $store = new DbalVerificationMarksStore($connection);
        $marks = new VerificationMarks($store, $this->site->clock);
        $checks = new ProofChecks($marks, $store, new SafeProofReader($this->site->web->client()), $this->site->dns, $this->site->clock);
        $marks->startDomainProof(Site::member('ada'), 'example.org');
        $this->site->clock->modify('+1 day');
        $marks->startDomainProof(Site::member('ada'), 'example.com');
        $this->site->clock->modify('+6 days');

        self::assertEquals(new RecheckReport(expiredChallenges: 1), $checks->recheckDue());
        self::assertNull($store->findChallenge(Site::member('ada'), 'example.org'));
        self::assertNotNull($store->findChallenge(Site::member('ada'), 'example.com'));
        self::assertEquals(new RecheckReport(), $checks->recheckDue());
        self::assertSame(0, new RecheckReport(expiredChallenges: 3)->total());
    }

    public function testTheBatchAndThePeriodAreTheirs(): void
    {
        $checks = new ProofChecks($this->site->marks, $this->site->store, new SafeProofReader($this->site->web->client()), $this->site->dns, $this->site->clock, 'P1D', 'PT0S', 1);
        $this->linked();
        $this->linked('bob');
        $this->site->web->down(self::SITE);
        $this->site->clock->modify('+1 day +1 second');

        self::assertEquals(new RecheckReport(revoked: 1), $checks->recheckDue());
        self::assertEquals(new RecheckReport(revoked: 1), $checks->recheckDue());
        self::assertEquals(new RecheckReport(), $checks->recheckDue());
    }

    private function start(): DomainChallenge
    {
        return $this->site->marks->startDomainProof(Site::member('ada'), 'example.org');
    }

    private function linked(string $member = 'ada'): Mark
    {
        $this->site->web->answer(self::SITE, Site::linkingBack($member));

        return $this->site->checks->confirmLink(Site::member($member), Site::PROFILE.$member, self::SITE);
    }

    private function proven(): Mark
    {
        $challenge = $this->start();
        $this->site->dns->set(self::RECORD, [$challenge->proof->value()]);

        return $this->site->checks->confirmDomain(Site::member('ada'), 'example.org');
    }
}
