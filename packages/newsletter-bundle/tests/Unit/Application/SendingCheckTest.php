<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use Phil\MailAuthCheck\Dns\StaticTxtResolver;
use Phil\MailAuthCheck\Finding;
use Phil\MailAuthCheck\MailAuthCheck;
use Phil\NewsletterBundle\Application\Event\SendRunPaused;
use Phil\NewsletterBundle\Application\Event\SendRunResumed;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SendingBlocked;
use Phil\NewsletterBundle\Application\Handler\SendCampaignHandler;
use Phil\NewsletterBundle\Application\ListRecipients;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Sending\SenderProfile;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;
use Phil\NewsletterBundle\Application\Sending\SendingVerdict;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\ComplaintLimit;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\SenderDns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SendingCheck::class)]
#[CoversClass(SendingVerdict::class)]
#[CoversClass(SendingBlocked::class)]
#[CoversClass(ComplaintLimit::class)]
#[CoversClass(SendRuns::class)]
#[CoversClass(SendCampaignHandler::class)]
final class SendingCheckTest extends TestCase
{
    private const string NO_DMARC = 'No DMARC record applies to example.com: publish one at _dmarc.example.com, at least "v=DMARC1; p=none".';

    private Newsletter $newsletter;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->newsletter->list('news', false);
    }

    public function testAProfileWhoseSpfDkimAndDmarcPassAndAlignMaySend(): void
    {
        $verdict = $this->check(SenderDns::records())->profile(null);

        self::assertTrue($verdict->canSend());
        self::assertSame(['default', null, 0, 0], [$verdict->profile, $verdict->blockedBy, $verdict->sent, $verdict->complained]);
        self::assertContains('dmarc.return-path-aligned', $this->codes($verdict));
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, SenderProfile, string}>
     */
    public static function untrustedSenders(): iterable
    {
        $profile = new SenderProfile('default', 'news@example.com', dkimSelectors: ['s1'], identity: Newsletter::identity());

        yield 'no SPF' => [['example.com' => []] + SenderDns::records(), $profile, 'spf.missing'];
        yield 'no DKIM key' => [['s1._domainkey.example.com' => []] + SenderDns::records(), $profile, 'dkim.missing'];
        yield 'no DMARC' => [['_dmarc.example.com' => []] + SenderDns::records(), $profile, 'dmarc.missing'];
        yield 'no DKIM selector named' => [SenderDns::records(), new SenderProfile('default', 'news@example.com', identity: Newsletter::identity()), 'dkim.no-selector'];
        yield 'an SPF include missing' => [SenderDns::records(), new SenderProfile('default', 'news@example.com', dkimSelectors: ['s1'], spfIncludes: ['_spf.provider.example'], identity: Newsletter::identity()), 'spf.include-missing'];
        yield 'a return path without SPF' => [SenderDns::records(), new SenderProfile('default', 'news@example.com', dkimSelectors: ['s1'], returnPathDomain: 'bounces.example.org', identity: Newsletter::identity()), 'return-path.missing'];
    }

    /**
     * @param array<string, list<string>> $records
     */
    #[DataProvider('untrustedSenders')]
    public function testAProfileReceiversWouldNotTrustIsBlocked(array $records, SenderProfile $profile, string $code): void
    {
        $verdict = $this->check($records, $profile)->profile('default');

        self::assertFalse($verdict->canSend());
        self::assertSame(PauseReason::Authentication, $verdict->blockedBy);
        self::assertContains($code, $this->codes($verdict));
    }

    public function testAProfileWhoseRecentMessagesWereReportedAsSpamIsBlocked(): void
    {
        $this->sentRun('c1', '-30 days', 60, 1);
        $this->sentRun('c2', '-1 day', 40, 0);
        $this->sentRun('c3', '-30 days -1 second', 1000, 0);
        $this->sentRun('c4', '-1 day', 1000, 0, 'promo');

        $verdict = $this->check(SenderDns::records())->profile('default');
        self::assertSame([PauseReason::Complaints, 100, 1], [$verdict->blockedBy, $verdict->sent, $verdict->complained]);

        self::assertNull($this->check(SenderDns::records(), complaints: new ComplaintLimit(minimum: 101))->profile('default')->blockedBy);
        self::assertNull($this->check(SenderDns::records(), complaints: new ComplaintLimit(1.0))->profile('default')->blockedBy, 'At the limit, the profile may still send.');
        self::assertSame(PauseReason::Authentication, $this->check([])->profile('default')->blockedBy, 'What the DNS lacks is named first.');
    }

    public function testEachPartOfTheCheckIsTurnedOffOnItsOwn(): void
    {
        $this->sentRun('c1', '-1 day', 100, 50);

        $withoutDns = new SendingCheck($this->newsletter->campaigns, $this->newsletter->lists, $this->profiles(), $this->newsletter->runs, $this->newsletter->clock, null)->profile(null);
        self::assertSame([PauseReason::Complaints, [], 100, 50], [$withoutDns->blockedBy, $withoutDns->findings, $withoutDns->sent, $withoutDns->complained]);

        $withoutComplaints = new SendingCheck($this->newsletter->campaigns, $this->newsletter->lists, $this->profiles(), $this->newsletter->runs, $this->newsletter->clock, new MailAuthCheck(new StaticTxtResolver(SenderDns::records())), null)->profile(null);
        self::assertSame([null, 0, 0], [$withoutComplaints->blockedBy, $withoutComplaints->sent, $withoutComplaints->complained]);
    }

    public function testAProfileThatDoesNotSayWhoSendsIsHeldWhateverElseIsOffAndIsNotResumed(): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), 'ada@example.com', Newsletter::consent());
        $this->campaign('c1');
        $check = new SendingCheck($this->newsletter->campaigns, $this->newsletter->lists, $this->profiles(new SenderProfile('default', 'news@example.com')), $this->newsletter->runs, $this->newsletter->clock, null, null);
        $runs = $this->newsletter->sendRuns(check: $check);
        self::assertSame(PauseReason::Identification, $this->check([], new SenderProfile('default', 'news@example.com'))->profile(null)->blockedBy, 'It is named before what the DNS lacks.');

        new SendCampaignHandler($this->newsletter->campaigns, $this->newsletter->deliveries, new ListRecipients($this->newsletter->subscribers), $this->newsletter->bus, $this->newsletter->clock, $runs, false)(new SendCampaign('c1'));

        $id = SendRun::idFor('c1', 1);
        self::assertSame([SendRunStatus::Paused, PauseReason::Identification], [$runs->get($id)->status, $runs->get($id)->pauseReason]);

        try {
            $runs->resume($id);
            self::fail('The run was resumed.');
        } catch (SendingBlocked $sendingBlocked) {
            self::assertStringContainsString('set phil_newsletter.profiles.default.identity', $sendingBlocked->getMessage());
            self::assertSame(PauseReason::Identification, $sendingBlocked->verdict->blockedBy);
        }

        self::assertSame(SendRunStatus::Paused, $runs->get($id)->status);
    }

    public function testACampaignIsCheckedUnderItsOwnProfileElseItsLists(): void
    {
        $this->newsletter->list('offers', false, profile: 'promo');
        $this->campaign('own', 'list-news-default', 'promo');
        $this->campaign('lists', 'list-offers-default');
        $check = $this->check(SenderDns::records());

        $this->campaign('orphan', 'list-gone');
        self::assertSame('default', $check->campaign('orphan')->profile);
        self::assertSame(['promo', 'promo'], [$check->campaign('own')->profile, $check->campaign('lists')->profile]);

        $this->expectExceptionObject(NotFound::of('campaign', 'none'));
        $check->campaign('none');
    }

    public function testACampaignOfABlockedProfileIsQueuedAndHeldUntilTheDnsIsFixed(): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), 'ada@example.com', Newsletter::consent());
        $this->campaign('c1');
        $blocked = $this->newsletter->sendRuns(check: $this->check(['_dmarc.example.com' => []] + SenderDns::records()));

        new SendCampaignHandler($this->newsletter->campaigns, $this->newsletter->deliveries, new ListRecipients($this->newsletter->subscribers), $this->newsletter->bus, $this->newsletter->clock, $blocked, false)(new SendCampaign('c1'));

        $id = SendRun::idFor('c1', 1);
        $run = $blocked->get($id);
        self::assertSame([SendRunStatus::Paused, PauseReason::Authentication, 1, 0], [$run->status, $run->pauseReason, $run->queued, $run->count(SendRunCounter::Sent)]);
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
        self::assertEquals([new SendRunPaused($id, 'c1', PauseReason::Authentication, $this->newsletter->clock->now())], $this->events(SendRunPaused::class));

        try {
            $blocked->resume($id);
            self::fail('The run was resumed.');
        } catch (SendingBlocked $sendingBlocked) {
            self::assertSame('The sender profile "default" cannot send: '.self::NO_DMARC, $sendingBlocked->getMessage());
            self::assertSame(PauseReason::Authentication, $sendingBlocked->verdict->blockedBy);
        }

        self::assertSame(SendRunStatus::Paused, $blocked->get($id)->status);
        self::assertSame([], $this->events(SendRunResumed::class));
        $queued = \count($this->newsletter->bus->messages(SendDelivery::class));

        $this->newsletter->sendRuns(check: $this->check(SenderDns::records()))->resume($id);

        self::assertSame(SendRunStatus::Running, $blocked->get($id)->status);
        self::assertCount($queued + 1, $this->newsletter->bus->messages(SendDelivery::class));
    }

    public function testTheRefusalNamesEachFailure(): void
    {
        $verdict = new SendingVerdict('news', PauseReason::Authentication, [Finding::fail('spf', 'a', 'No SPF.'), Finding::warning('dkim', 'b', 'A short key.'), Finding::fail('dmarc', 'c', 'No DMARC.')], 0, 0);

        self::assertSame('The sender profile "news" cannot send: No SPF. No DMARC.', SendingBlocked::unauthenticated($verdict)->getMessage());
    }

    public function testAListThatChangesOfProfileLeavesItsHistoryToTheProfileItSentUnder(): void
    {
        $runs = $this->newsletter->sendRuns(profiles: $this->profiles());
        $sent = $runs->start($this->campaign('c1'));
        $this->newsletter->runs->add($sent->id, SendRunCounter::Sent, 100);
        $this->newsletter->runs->add($sent->id, SendRunCounter::Complained, 50);
        self::assertSame('default', $runs->get($sent->id)->senderProfile);

        $this->newsletter->list('news', false, profile: 'promo');
        $check = $this->check(SenderDns::records());
        $next = $runs->current($this->campaign('c2'));

        self::assertSame([PauseReason::Complaints, 100, 50], [$check->profile('default')->blockedBy, $check->profile('default')->sent, $check->profile('default')->complained]);
        self::assertSame(['promo', null, 0], [$check->run($next)->profile, $check->run($next)->blockedBy, $check->run($next)->sent]);
        self::assertSame(['default', PauseReason::Complaints], [$check->run($sent)->profile, $check->run($sent)->blockedBy], 'A run is checked under the profile it sends under.');
        self::assertSame('promo', $check->run(new SendRun('old', 'c1', 9, $this->newsletter->clock->now()))->profile, 'A run that keeps none goes by its campaign.');
    }

    public function testARunKeepsTheProfileOfItsCampaignElseOfItsListElseTheDefaultOne(): void
    {
        $this->newsletter->list('offers', false, profile: 'promo');
        $runs = $this->newsletter->sendRuns(profiles: $this->profiles());

        self::assertSame('promo', $runs->start($this->campaign('own', profile: 'promo'))->senderProfile);
        self::assertSame('promo', $runs->start($this->campaign('lists', 'list-offers-default'))->senderProfile);
        self::assertSame('default', $runs->start($this->campaign('orphan', 'list-gone'))->senderProfile);

        $unwired = $this->newsletter->sendRuns();
        self::assertSame(['promo', null], [$unwired->start($this->campaign('own2', profile: 'promo'))->senderProfile, $unwired->start($this->campaign('lists2', 'list-offers-default'))->senderProfile]);
    }

    public function testARunIsHeldAndResumedUnderTheProfileItKeeps(): void
    {
        $runs = $this->newsletter->sendRuns(check: $this->check(['_dmarc.example.com' => []] + SenderDns::records()), profiles: $this->profiles());
        $run = $runs->start($this->campaign('c1'));
        $this->newsletter->lists->save(new MailingList('list-news-default', Site::default(), 'news', 'News', false, 'none', $this->newsletter->clock->now()));

        $runs->holdUnlessSendable($run);
        self::assertSame(PauseReason::Authentication, $runs->get($run->id)->pauseReason);

        $this->expectException(SendingBlocked::class);
        $this->expectExceptionMessageIsOrContains('The sender profile "default" cannot send');
        $runs->resume($run->id);
    }

    public function testAnOperatorMayResumeARunHeldForTheComplaintsOfItsProfile(): void
    {
        $this->sentRun('c1', '-1 day', 100, 50);
        $this->campaign('c2');
        $runs = $this->newsletter->sendRuns(check: $this->check(SenderDns::records()));
        $run = new SendRun(SendRun::idFor('c2', 1), 'c2', 1, $this->newsletter->clock->now());
        $this->newsletter->runs->create($run);

        $runs->holdUnlessSendable($run);
        self::assertSame(PauseReason::Complaints, $runs->get($run->id)->pauseReason);

        $runs->holdUnlessSendable($runs->get($run->id));
        self::assertCount(1, $this->events(SendRunPaused::class), 'A run already paused is left as it is.');

        $runs->resume($run->id);
        self::assertSame(SendRunStatus::Running, $runs->get($run->id)->status);
    }

    public function testARunOfATrustedProfileIsNotHeld(): void
    {
        $this->campaign('c1');
        $run = new SendRun(SendRun::idFor('c1', 1), 'c1', 1, $this->newsletter->clock->now());
        $this->newsletter->runs->create($run);

        $this->newsletter->sendRuns(check: $this->check(SenderDns::records()))->holdUnlessSendable($run);
        $this->newsletter->sendRuns()->holdUnlessSendable($run);

        self::assertSame(SendRunStatus::Running, $this->newsletter->runs->get($run->id)?->status);
        self::assertSame([], $this->events(SendRunPaused::class));
    }

    /**
     * @param array<string, list<string>> $records
     */
    private function check(array $records, ?SenderProfile $profile = null, ComplaintLimit $complaints = new ComplaintLimit()): SendingCheck
    {
        return new SendingCheck($this->newsletter->campaigns, $this->newsletter->lists, $this->profiles($profile), $this->newsletter->runs, $this->newsletter->clock, new MailAuthCheck(new StaticTxtResolver($records)), $complaints);
    }

    private function profiles(?SenderProfile $default = null): SenderProfiles
    {
        return new SenderProfiles([
            $default ?? new SenderProfile('default', 'news@example.com', dkimSelectors: ['s1'], identity: Newsletter::identity()),
            new SenderProfile('promo', 'offers@example.com', dkimSelectors: ['s1'], identity: Newsletter::identity()),
        ], 'default');
    }

    private function campaign(string $id, string $list = 'list-news-default', ?string $profile = null): Campaign
    {
        $campaign = new Campaign($id, Site::default(), $list, 'Hello', 'Hi', senderProfile: $profile);
        $this->newsletter->campaigns->save($campaign);

        return $campaign;
    }

    private function sentRun(string $campaign, string $startedAt, int $sent, int $complained, ?string $profile = null): void
    {
        $this->campaign($campaign, profile: $profile);
        $id = SendRun::idFor($campaign, 1);
        $this->newsletter->runs->create(new SendRun($id, $campaign, 1, $this->newsletter->clock->now()->modify($startedAt)));
        $this->newsletter->runs->add($id, SendRunCounter::Sent, $sent);
        $this->newsletter->runs->add($id, SendRunCounter::Complained, $complained);
    }

    /**
     * @return list<string>
     */
    private function codes(SendingVerdict $verdict): array
    {
        return array_map(static fn (Finding $finding): string => $finding->code, $verdict->findings);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function events(string $class): array
    {
        return array_values(array_filter($this->newsletter->events->events, static fn (object $event): bool => $event instanceof $class));
    }
}
