<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Infrastructure;

use DateTimeZone;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\RenewalReminders;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Infrastructure\Commerce\AttachedOrganizations;
use Phil\MembershipBundle\Infrastructure\Commerce\SubscriptionMemberships;
use Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand;
use Phil\MembershipBundle\Infrastructure\Http\CardController;
use Phil\MembershipBundle\Infrastructure\Privacy\MembershipPrivacy;
use Phil\MembershipBundle\Tests\Unit\Support\InMemoryMemberships;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use Phil\MembershipBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(SubscriptionMemberships::class)]
#[CoversClass(AttachedOrganizations::class)]
#[CoversClass(CardController::class)]
#[CoversClass(RemindRenewalsCommand::class)]
#[CoversClass(MembershipPrivacy::class)]
final class AdaptersTest extends TestCase
{
    private InMemoryMemberships $repository;

    private Memberships $memberships;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMemberships();
        $this->memberships = new Memberships($this->repository, Levels::catalog(), new DateTimeZone('America/Toronto'));
    }

    public function testEachPaidPeriodOfAMembershipOfferGrantsOrExtends(): void
    {
        $listener = new SubscriptionMemberships($this->memberships, Levels::catalog());
        $listener->onRenewed(new SubscriptionRenewed('sub-1', 'ada', 'family-monthly', 1, Levels::at('2026-02-01'), 'A-1', Levels::at('2026-01-01')));
        $listener->onRenewed(new SubscriptionRenewed('sub-1', 'ada', 'individual-yearly', 2, Levels::at('2027-02-01'), 'A-2', Levels::at('2026-02-01')));
        $listener->onRenewed(new SubscriptionRenewed('sub-2', 'ada', 'newsletter', 1, Levels::at('2026-02-01'), null, Levels::at('2026-01-01')));

        $held = $this->repository->heldBy('ada');

        self::assertCount(1, $held);
        self::assertSame('individual', $held[0]->level());
        self::assertEquals(Levels::at('2027-02-01'), $held[0]->endsAt());
        self::assertTrue($held[0]->source()->equals(Source::subscription('sub-1')));
        self::assertEquals(Levels::at('2026-01-01'), $held[0]->memberSince);

        $listener->onEnded(new SubscriptionEnded('sub-1', 'ada', 'individual-yearly', SubscriptionEnding::Cancelled, Levels::at('2026-03-01')));

        self::assertSame(MembershipStatus::Cancelled, $held[0]->statusAt(Levels::at('2026-03-01')));
    }

    public function testAnAttachedMemberBelongsToTheHolder(): void
    {
        $family = $this->memberships->grant('acme', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($family->id, 'bob', Levels::at('2026-01-01'));
        $other = $this->memberships->grant('guild', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($other->id, 'bob', Levels::at('2026-01-01'));
        $again = $this->memberships->grant('acme', 'family', Source::purchase('A-1'), Levels::at('2026-01-01'));
        $this->memberships->attach($again->id, 'bob', Levels::at('2026-01-01'));
        $old = $this->memberships->grant('old', 'family', Source::manual(), Levels::at('2020-01-01'));
        $this->memberships->attach($old->id, 'bob', Levels::at('2020-01-01'));

        self::assertSame(['acme', 'guild'], new AttachedOrganizations($this->repository, new MockClock('2026-06-01'))->organizationsOf('bob'));
        self::assertSame([], new AttachedOrganizations($this->repository, new MockClock('2026-06-01'))->organizationsOf('nobody'));
    }

    public function testTheOrganizationsReadAreBounded(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $membership = $this->memberships->grant(\sprintf('org-%03d', $i), 'family', Source::manual(), Levels::at('2026-01-01'));
            $this->memberships->attach($membership->id, 'bob', Levels::at('2026-01-01'));
        }

        $organizations = new AttachedOrganizations($this->repository, new MockClock('2026-06-01'))->organizationsOf('bob');

        self::assertCount(100, $organizations);
        self::assertSame('org-099', $organizations[99]);
    }

    public function testACardAnswersItsStatusAsJson(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $controller = new CardController(new Standing($this->repository, Levels::catalog()), new MockClock(Levels::at('2026-06-01')));

        $response = $controller($membership->cardCode);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'new', 'in_good_standing' => true, 'level' => 'individual', 'valid_until' => '2027-01-01T00:00:00-05:00'], json_decode((string) $response->getContent(), true));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        $unknown = $controller(str_repeat('0', 32));

        self::assertSame(404, $unknown->getStatusCode());
        self::assertSame(['status' => 'unknown'], json_decode((string) $unknown->getContent(), true));
        self::assertSame('no-store, private', $unknown->headers->get('Cache-Control'));
        self::assertSame('noindex', $unknown->headers->get('X-Robots-Tag'));
    }

    public function testALifetimeCardHasNoEnd(): void
    {
        $membership = $this->memberships->grant('ada', 'honorary', Source::manual(), Levels::at('2026-01-01'));
        $response = new CardController(new Standing($this->repository, Levels::catalog()), new MockClock(Levels::at('2026-06-01')))($membership->cardCode);

        $body = json_decode((string) $response->getContent(), true);

        self::assertIsArray($body);
        self::assertArrayHasKey('valid_until', $body);
        self::assertNull($body['valid_until']);
    }

    public function testTheCommandDispatchesTheReminders(): void
    {
        $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2025-07-01'));
        $dispatcher = new RecordingDispatcher();
        $command = new RemindRenewalsCommand(new RenewalReminders($this->repository, $dispatcher, 30, 10), new MockClock(Levels::at('2026-06-10')));
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('1 renewal reminders dispatched.', $output->fetch());
        self::assertCount(1, $dispatcher->events);
    }

    public function testTheAccessRequestListsTheMembershipsAndLeavesTheCardOut(): void
    {
        $family = $this->memberships->grant('ada', 'family', Source::subscription('sub-1'), Levels::at('2026-01-01'));
        $this->memberships->attach($family->id, 'bob', Levels::at('2026-01-02'));
        $this->memberships->recordUse($family->id, 'ticket-1', 'bob', Levels::at('2026-02-01'));

        $privacy = new MembershipPrivacy($this->repository);

        self::assertSame('membership', $privacy->module()->value);
        self::assertSame([
            'memberships' => [[
                'membership' => $family->id,
                'level' => 'family',
                'source' => 'subscription',
                'source_reference' => 'sub-1',
                'member_since' => '2026-01-01T00:00:00-05:00',
                'continuous_since' => '2026-01-01T00:00:00-05:00',
                'ends_at' => '2027-01-01T00:00:00-05:00',
                'cancelled_at' => null,
                'attached_members' => ['bob'],
                'uses' => [['usage' => 'ticket-1', 'beneficiary' => 'bob', 'used_at' => '2026-02-01T00:00:00-05:00']],
            ]],
            'attached_to' => [],
        ], $privacy->export(DataSubject::fromString('ada')));
        self::assertSame(['memberships' => [], 'attached_to' => [['membership' => $family->id, 'level' => 'family', 'ends_at' => '2027-01-01T00:00:00-05:00']]], $privacy->export(DataSubject::fromString('bob')));
        self::assertSame([], $privacy->export(DataSubject::fromString('eve')));
        self::assertStringNotContainsString($family->cardCode, (string) json_encode($privacy->export(DataSubject::fromString('ada'))));
    }
}
