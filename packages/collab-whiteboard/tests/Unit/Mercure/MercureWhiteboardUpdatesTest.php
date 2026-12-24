<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Mercure;

use Phil\CollabWhiteboard\Collaboration\Change;
use Phil\CollabWhiteboard\Collaboration\FollowMode;
use Phil\CollabWhiteboard\Collaboration\LaserPointer;
use Phil\CollabWhiteboard\Collaboration\PresenterView;
use Phil\CollabWhiteboard\Collaboration\Viewport;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Mercure\MercureWhiteboardUpdates;
use Phil\CollabWhiteboard\Operation\Erase;
use Phil\CollabWhiteboard\Point;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

#[CoversClass(MercureWhiteboardUpdates::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class MercureWhiteboardUpdatesTest extends TestCase
{
    /** @var list<Update> */
    private array $published = [];

    public function testEachUpdateIsPrivateOnTheTopicOfItsBoard(): void
    {
        $updates = new MercureWhiteboardUpdates($this->hub());

        $updates->changed(new Change('b/1', 3, 'ana', new Erase(['é/1'])));
        $updates->pointed(new LaserPointer('b/1', 'ana', new Point(1, 2)));
        $updates->presented(new PresenterView('b/1', 'fay', new Viewport(new Rectangle(0, 0, 10, 10)), FollowMode::Once));

        self::assertCount(3, $this->published);

        foreach ($this->published as $update) {
            self::assertSame(['phil-collab-whiteboard/boards/b%2F1'], $update->getTopics());
            self::assertTrue($update->isPrivate());
            self::assertNull($update->getId());
        }

        self::assertSame('{"type":"change","version":3,"by":"ana","operation":{"op":"erase","ids":["é/1"]}}', $this->published[0]->getData());
        self::assertSame('{"type":"laser","by":"ana","x":1,"y":2}', $this->published[1]->getData());
        self::assertSame('{"type":"view","by":"fay","follow":"once","x":0,"y":0,"width":10,"height":10}', $this->published[2]->getData());
    }

    public function testTheTopicIsTheApplications(): void
    {
        $updates = new MercureWhiteboardUpdates($this->hub(), 'https://example.com/boards/{id}/live');

        self::assertSame('https://example.com/boards/a%20b/live', $updates->topic('a b'));
        self::assertSame('https://public.test/mercure?match='.rawurlencode('https://example.com/boards/a%20b/live'), $updates->subscribeUrl('a b'));
    }

    public function testTheSubscriptionAddsItsTopicToAQuery(): void
    {
        $hub = new MockHub('https://hub.test/mercure', new StaticTokenProvider('t'), static fn (Update $update): string => 'id', publicUrl: 'https://public.test/mercure?a=1');

        self::assertSame('https://public.test/mercure?a=1&match=phil-collab-whiteboard%2Fboards%2Fb', new MercureWhiteboardUpdates($hub)->subscribeUrl('b'));
    }

    public function testAHubOfTheFormerProtocolIsGivenTheTopicParameter(): void
    {
        $hub = new MockHub('https://hub.test/mercure', new StaticTokenProvider('t'), static fn (Update $update): string => 'id', protocolVersion: ProtocolVersion::Legacy);

        self::assertSame('https://hub.test/mercure?topic=phil-collab-whiteboard%2Fboards%2Fb', new MercureWhiteboardUpdates($hub)->subscribeUrl('b'));
    }

    public function testTheTopicHoldsTheBoardId(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The topic of a board holds {id}.'));

        new MercureWhiteboardUpdates($this->hub(), 'boards/main');
    }

    private function hub(): MockHub
    {
        return new MockHub('https://hub.test/mercure', new StaticTokenProvider('t'), function (Update $update): string {
            $this->published[] = $update;

            return 'id';
        }, publicUrl: 'https://public.test/mercure');
    }
}
