<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use Phil\TrustLevelsBundle\Infrastructure\Messenger\EvaluateAllMembersHandler;
use Phil\TrustLevelsBundle\Infrastructure\Messenger\EvaluateMemberHandler;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(EvaluateMemberHandler::class)]
#[CoversClass(EvaluateAllMembersHandler::class)]
#[CoversClass(EvaluateMember::class)]
final class MessengerHandlersTest extends TestCase
{
    public function testTheMemberNamedIsEvaluated(): void
    {
        $world = new World()->acts('member-1', 2);

        new EvaluateMemberHandler($world->evaluations)(new EvaluateMember('member-1'));

        self::assertSame('basic', $world->trust->levelOf('member-1'));
    }

    public function testOneMessagePerMemberIsSentOnTheBus(): void
    {
        $world = new World()->acts('member-1', 2)->acts('member-2', 0)->acts('member-3', 1);
        $bus = $this->bus();

        $handler = new EvaluateAllMembersHandler($world->evaluations, $bus, 2);
        $handler();

        self::assertEquals([new EvaluateMember('member-1'), new EvaluateMember('member-2'), new EvaluateMember('member-3')], $bus->messages);
        self::assertSame([[null, 2], ['member-2', 2]], $world->activities->pages);
        self::assertSame('newcomer', $world->trust->levelOf('member-1'), 'The workers evaluate, not the handler.');
    }

    public function testWithoutABusEveryMemberIsEvaluatedHere(): void
    {
        $world = new World()->acts('member-1', 2)->acts('member-2', 1);

        $handler = new EvaluateAllMembersHandler($world->evaluations, null, 1);
        $handler();

        self::assertSame('basic', $world->trust->levelOf('member-1'));
        self::assertSame('basic', $world->trust->levelOf('member-2'));
        self::assertSame([[null, 1], ['member-1', 1], ['member-2', 1]], $world->activities->pages);
    }

    public function testTheDefaultBatchIsFiveHundred(): void
    {
        $world = new World();
        $bus = $this->bus();

        $withBus = new EvaluateAllMembersHandler($world->evaluations, $bus);
        $withBus();
        $withoutBus = new EvaluateAllMembersHandler($world->evaluations);
        $withoutBus();

        self::assertSame([[null, 500], [null, 500]], $world->activities->pages);
        self::assertSame([], $bus->messages);
    }

    /**
     * @return MessageBusInterface&object{messages: list<object>}
     */
    private function bus(): MessageBusInterface
    {
        return new class implements MessageBusInterface {
            /** @var list<object> */
            public array $messages = [];

            #[Override]
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->messages[] = $message;

                return new Envelope($message, $stamps);
            }
        };
    }
}
