<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CarpoolBundle\Application\Message\PurgeEndedEvents;
use Phil\CarpoolBundle\Infrastructure\Console\PurgeCommand;
use Phil\CarpoolBundle\Infrastructure\Conversation\ConversationLinks;
use Phil\CarpoolBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\CarpoolBundle\Infrastructure\Scheduler\CarpoolSchedule;
use Phil\CarpoolBundle\Infrastructure\Security\SignedInMember;
use Phil\CarpoolBundle\Infrastructure\Security\VotedEventAccess;
use Phil\CarpoolBundle\Infrastructure\UserBlocks\BlockedMembers;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(BlockedMembers::class)]
#[CoversClass(ConversationLinks::class)]
#[CoversClass(SignedInMember::class)]
#[CoversClass(VotedEventAccess::class)]
#[CoversClass(PurgeCommand::class)]
#[CoversClass(PurgeEndedEventsHandler::class)]
#[CoversClass(CarpoolSchedule::class)]
#[CoversClass(PurgeEndedEvents::class)]
final class AdaptersTest extends TestCase
{
    public function testTheBlocksHoldBothWaysWhileTheyLast(): void
    {
        $clock = new MockClock('2027-03-20 12:00:00 UTC');
        $store = new InMemoryUserBlocksStore();
        $blocks = new UserBlocks($store, $clock);
        $blocks->block('ada', 'bob');
        $blocks->block('eve', 'ada');
        $blocks->block('zoe', 'ada', $clock->now()->modify('+1 day'));
        $blocks->mute('ada', 'muted');
        $blocks->ignore('ignoring', 'ada');

        $meetings = new BlockedMembers($store, $clock);
        $others = ['zoe', 'muted', 'eve', 'ignoring', 'bob', 'stranger'];

        self::assertSame(['zoe', 'eve', 'bob'], $meetings->keptApart('ada', $others));
        self::assertSame(['ada'], $meetings->keptApart('bob', ['ada', 'eve']));
        self::assertSame([], $meetings->keptApart('ada', []));

        $clock->modify('+1 day');
        self::assertSame(['eve', 'bob'], $meetings->keptApart('ada', $others));
    }

    public function testTheBlocksOfManyMembersAreReadInBatches(): void
    {
        $clock = new MockClock('2027-03-20 12:00:00 UTC');
        $store = new InMemoryUserBlocksStore();
        $others = array_map(static fn (int $number): string => 'member-'.$number, range(0, 1000));

        foreach ([0, 499, 500, 1000] as $number) {
            new UserBlocks($store, $clock)->block('member-'.$number, 'ada');
        }

        self::assertSame(['member-0', 'member-499', 'member-500', 'member-1000'], new BlockedMembers($store, $clock)->keptApart('ada', $others));
    }

    public function testThePageToWriteToAMember(): void
    {
        $routes = new RouteCollection();
        self::assertNull(new ConversationLinks(new UrlGenerator($routes, new RequestContext()))->to('ada'));

        $routes->add('phil_conversation_start', new Route('/messages/new/{participant}'));
        self::assertSame('/messages/new/ada%20l', new ConversationLinks(new UrlGenerator($routes, new RequestContext()))->to('ada l'));
    }

    public function testTheMemberIsTheUserSignedIn(): void
    {
        $tokens = new TokenStorage();
        self::assertNull(new SignedInMember()->current());
        self::assertNull(new SignedInMember($tokens)->current());

        $tokens->setToken(new NullToken());
        self::assertNull(new SignedInMember($tokens)->current());
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));
        self::assertSame('ada', new SignedInMember($tokens)->current());
    }

    public function testTheVotersDecideOnTheEvent(): void
    {
        $event = new World()->event();
        $asked = [];
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static function (mixed $attribute, mixed $subject) use (&$asked): bool {
            $asked[] = [$attribute, $subject];

            return 'PHIL_CARPOOL_TEAM' === $attribute;
        });
        $access = new VotedEventAccess($checker);

        self::assertFalse($access->takesPart($event, 'ada'));
        self::assertTrue($access->isTeam($event, 'ada'));
        self::assertSame([['PHIL_CARPOOL_JOIN', $event], ['PHIL_CARPOOL_TEAM', $event]], $asked);
        self::assertFalse(new VotedEventAccess()->takesPart($event, 'ada'));
        self::assertFalse(new VotedEventAccess()->isTeam($event, 'ada'));
    }

    public function testTheCommandAndTheMessagePurge(): void
    {
        $world = new World();
        $world->event();
        $world->event('autumn');
        $world->travel('2027-04-25 18:00');

        $output = new BufferedOutput();

        self::assertSame(0, new PurgeCommand($world->events)(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('2 ended events purged.', $output->fetch());
        self::assertSame([0, 0, 0, 0], $world->rows());

        $world->event();
        new PurgeEndedEventsHandler($world->events)();
        self::assertSame([0, 0, 0, 0], $world->rows());
    }

    public function testTheScheduleRunsOnceADayAtItsUtcTime(): void
    {
        foreach (['04:00' => new CarpoolSchedule(), '23:15' => new CarpoolSchedule('23:15')] as $time => $provider) {
            $messages = $provider->getSchedule()->getRecurringMessages();
            self::assertCount(1, $messages);
            $trigger = $messages[0]->getTrigger();
            $first = $trigger->getNextRunDate(new DateTimeImmutable('tomorrow UTC'));
            self::assertNotNull($first);
            self::assertSame($time.' UTC', $first->format('H:i e'));
            $second = $trigger->getNextRunDate($first);
            self::assertNotNull($second);
            self::assertSame(86400, $second->getTimestamp() - $first->getTimestamp());
            $context = new MessageContext('phil_carpool', $messages[0]->getId(), $trigger, $first);
            self::assertContainsOnlyInstancesOf(PurgeEndedEvents::class, $messages[0]->getMessages($context));
        }
    }
}
