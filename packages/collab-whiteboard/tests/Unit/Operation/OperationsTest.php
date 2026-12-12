<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Operation\Clear;
use Phil\CollabWhiteboard\Operation\Connect;
use Phil\CollabWhiteboard\Operation\DrawStroke;
use Phil\CollabWhiteboard\Operation\Erase;
use Phil\CollabWhiteboard\Operation\Move;
use Phil\CollabWhiteboard\Operation\Operation;
use Phil\CollabWhiteboard\Operation\Operations;
use Phil\CollabWhiteboard\Operation\PlaceNode;
use Phil\CollabWhiteboard\Operation\ReplaceScene;
use Phil\CollabWhiteboard\Operation\Restack;
use Phil\CollabWhiteboard\Operation\UpdateEdge;
use Phil\CollabWhiteboard\Operation\UpdateNode;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Operations::class)]
#[CoversClass(DrawStroke::class)]
#[CoversClass(PlaceNode::class)]
#[CoversClass(UpdateNode::class)]
#[CoversClass(Connect::class)]
#[CoversClass(UpdateEdge::class)]
#[CoversClass(Move::class)]
#[CoversClass(Erase::class)]
#[CoversClass(Restack::class)]
#[CoversClass(Clear::class)]
#[CoversClass(ReplaceScene::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class OperationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, class-string<Operation>}>
     */
    public static function operations(): iterable
    {
        yield 'draw' => ['{"op":"draw","stroke":{"id":"s3","kind":"line","points":[[0,0],[5,5]],"width":2}}', DrawStroke::class];
        yield 'place' => ['{"op":"place","node":{"id":"c","type":"text","text":"New","x":0,"y":100,"width":100,"height":50}}', PlaceNode::class];
        yield 'update a node' => ['{"op":"update-node","node":{"id":"a","type":"text","text":"Changed","x":0,"y":0,"width":100,"height":50,"color":"2"}}', UpdateNode::class];
        yield 'connect' => ['{"op":"connect","edge":{"id":"f","fromNode":"b","toNode":"a","toEnd":"none"}}', Connect::class];
        yield 'update an edge' => ['{"op":"update-edge","edge":{"id":"e","fromNode":"a","toNode":"b","label":"then"}}', UpdateEdge::class];
        yield 'move' => ['{"op":"move","ids":["a","s1"],"dx":3,"dy":-4}', Move::class];
        yield 'erase' => ['{"op":"erase","ids":["b"]}', Erase::class];
        yield 'restack to the front' => ['{"op":"restack","id":"s1","to":"front"}', Restack::class];
        yield 'restack to the back' => ['{"op":"restack","id":"b","to":"back"}', Restack::class];
        yield 'clear' => ['{"op":"clear"}', Clear::class];
    }

    /**
     * @param class-string<Operation> $class
     */
    #[DataProvider('operations')]
    public function testAnOperationReadsBackAsItIsSent(string $json, string $class): void
    {
        $operations = new Operations();
        $operation = $operations->decode($json);

        self::assertInstanceOf($class, $operation);
        self::assertJsonStringEqualsJsonString($json, json_encode($operation->toArray(), \JSON_THROW_ON_ERROR));
        self::assertEquals($operation, $operations->fromArray($operation->toArray()));
        self::assertEquals($operation, $operations->fromArray(json_decode($json, false, 32, \JSON_THROW_ON_ERROR)));
    }

    public function testEachOperationAppliesToTheScene(): void
    {
        $operations = new Operations();
        $scene = Boards::scene();

        $drawn = $operations->decode('{"op":"draw","stroke":{"id":"s3","kind":"line","points":[[0,0],[5,5]]}}')->appliedTo($scene);
        self::assertSame('s3', $drawn->strokes[2]->id);

        $placed = $operations->decode('{"op":"place","node":{"id":"c","type":"text","text":"New","x":0,"y":100,"width":100,"height":50}}')->appliedTo($scene);
        self::assertSame('c', $placed->canvas->nodes[2]->id);
        self::assertCount(2, $placed->strokes);

        $updated = $operations->decode('{"op":"update-node","node":{"id":"a","type":"text","text":"Changed","x":0,"y":0,"width":100,"height":50}}')->appliedTo($scene);
        self::assertSame('Changed', $this->text($updated->canvas->node('a')));

        $connected = $operations->decode('{"op":"connect","edge":{"id":"f","fromNode":"b","toNode":"a"}}')->appliedTo($scene);
        self::assertSame('f', $connected->canvas->edges[1]->id);

        $relabelled = $operations->decode('{"op":"update-edge","edge":{"id":"e","fromNode":"a","toNode":"b","label":"then"}}')->appliedTo($scene);
        self::assertSame('then', $relabelled->canvas->edge('e')?->label);

        $moved = $operations->decode('{"op":"move","ids":["a","s1"],"dx":3,"dy":-4}')->appliedTo($scene);
        self::assertSame(3, $moved->canvas->node('a')?->box->x);
        self::assertSame([[3, -4], [13, 6]], $moved->stroke('s1')?->toArray()['points']);

        $erased = $operations->decode('{"op":"erase","ids":["b"]}')->appliedTo($scene);
        self::assertNull($erased->canvas->node('b'));

        $front = $operations->decode('{"op":"restack","id":"s1","to":"front"}')->appliedTo($scene);
        self::assertSame(['s2', 's1'], array_map(static fn (Stroke $stroke): string => $stroke->id, $front->strokes));

        $back = $operations->decode('{"op":"restack","id":"b","to":"back"}')->appliedTo($scene);
        self::assertSame(['b', 'a'], array_map(static fn (Node $node): string => $node->id, $back->canvas->nodes));

        self::assertSame(0, $operations->decode('{"op":"clear"}')->appliedTo($scene)->elementCount());
    }

    public function testAnEdgeToItsOwnCardIsRead(): void
    {
        $operation = new Operations()->decode('{"op":"connect","edge":{"id":"loop","fromNode":"a","toNode":"a","fromEnd":"arrow"}}');

        self::assertInstanceOf(Connect::class, $operation);
        self::assertSame(EdgeEnd::Arrow, $operation->edge->fromEnd);
        self::assertCount(2, $operation->appliedTo(Boards::scene())->canvas->edges);
    }

    /**
     * @return iterable<string, array{Operation, string}>
     */
    public static function operationsThatDoNotApply(): iterable
    {
        yield 'a stroke whose id is taken' => [new DrawStroke(Boards::stroke('a')), 'The id "a" is already taken.'];
        yield 'a card whose id is taken' => [new PlaceNode(Boards::text('s1')), 'is already taken'];
        yield 'a card whose id is taken by a card' => [new PlaceNode(Boards::text('a')), 'already taken'];
        yield 'an erased card' => [new UpdateNode(Boards::text('z')), 'no node has the id "z"'];
        yield 'an edge to an erased card' => [new Connect(new Edge('f', 'a', 'z')), 'no node has the id "z"'];
        yield 'an erased edge' => [new UpdateEdge(new Edge('f', 'a', 'b')), 'no edge has the id "f"'];
    }

    #[DataProvider('operationsThatDoNotApply')]
    public function testAnOperationThatDoesNotApplyIsRefused(Operation $operation, string $message): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains($message);

        $operation->appliedTo(Boards::scene());
    }

    public function testOnlyClearingAndReplacingNeedAFacilitator(): void
    {
        $scene = Boards::scene();

        foreach ([new DrawStroke(Boards::stroke('x')), new PlaceNode(Boards::text('x')), new UpdateNode(Boards::text('a')), new Connect(new Edge('x', 'a', 'b')), new UpdateEdge(new Edge('e', 'a', 'b')), new Move([], 0, 0), new Erase([]), new Restack('a', true)] as $operation) {
            self::assertSame(Role::Editor, $operation->requiredRole(), $operation::class);
        }

        self::assertSame(Role::Facilitator, new Clear()->requiredRole());
        self::assertSame(Role::Facilitator, new ReplaceScene($scene)->requiredRole());
    }

    public function testAReplacementGivesItsSceneAndTravelsAsANotice(): void
    {
        $imported = new Scene(strokes: [Boards::stroke('x')]);
        $operation = new ReplaceScene($imported);

        self::assertSame($imported, $operation->appliedTo(Boards::scene()));
        self::assertSame(['op' => 'replace'], $operation->toArray());
    }

    public function testAReplacementIsNeverReadFromAParticipant(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        new Operations()->decode('{"op":"replace"}');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidOperations(): iterable
    {
        yield 'not JSON' => ['{"op":', 'An operation is JSON: Syntax error'];
        yield 'too deep' => [str_repeat('[', 33).str_repeat(']', 33), 'An operation is JSON: Maximum stack depth exceeded'];
        yield 'not an object' => ['"clear"', 'An operation is an object.'];
        yield 'no name' => ['{}', 'An operation is one of draw, place, update-node, connect, update-edge, move, erase, restack and clear.'];
        yield 'an unknown name' => ['{"op":"undo"}', 'An operation is one of'];
        yield 'a draw without its stroke' => ['{"op":"draw"}', 'A stroke is an object.'];
        yield 'a place without its node' => ['{"op":"place"}', 'The canvas is invalid at nodes[0]'];
        yield 'an update without its node' => ['{"op":"update-node","node":{"id":"a"}}', 'The canvas is invalid at nodes[0]'];
        yield 'a connection without its edge' => ['{"op":"connect"}', 'An edge is an object.'];
        yield 'an edge update that is not an object' => ['{"op":"update-edge","edge":[1]}', 'The canvas is invalid at edges[0]'];
        yield 'an edge without its ends' => ['{"op":"connect","edge":{"id":"f"}}', 'The canvas is invalid at edges[0]'];
        yield 'an edge with an empty end' => ['{"op":"connect","edge":{"id":"f","fromNode":"","toNode":"a"}}', 'The canvas is invalid at edges[0].fromNode'];
        yield 'an edge whose ends are not strings' => ['{"op":"connect","edge":{"id":"f","fromNode":1,"toNode":"a"}}', 'The canvas is invalid at edges[0].fromNode'];
        yield 'a move without ids' => ['{"op":"move","dx":1,"dy":1}', 'The ids of an operation are a list of at most 5000 strings.'];
        yield 'a move with ids that are not a list' => ['{"op":"move","ids":{"a":"a"},"dx":1,"dy":1}', 'The ids of an operation are a list'];
        yield 'a move with an empty id' => ['{"op":"move","ids":[""],"dx":1,"dy":1}', 'An id is a string that is not empty.'];
        yield 'a move with an id that is not a string' => ['{"op":"move","ids":[1],"dx":1,"dy":1}', 'An id is a string that is not empty.'];
        yield 'a move without its offset' => ['{"op":"move","ids":["a"],"dy":1}', 'A move is an integer of at most 20000000 units.'];
        yield 'a move of a fraction' => ['{"op":"move","ids":["a"],"dx":1,"dy":0.5}', 'A move is an integer'];
        yield 'a move too far to the right' => ['{"op":"move","ids":["a"],"dx":20000001,"dy":0}', 'A move is an integer'];
        yield 'a move too far up' => ['{"op":"move","ids":["a"],"dx":0,"dy":-20000001}', 'A move is an integer'];
        yield 'an erase without ids' => ['{"op":"erase"}', 'The ids of an operation are a list'];
        yield 'a restack without its id' => ['{"op":"restack","to":"front"}', 'An id is a string that is not empty.'];
        yield 'a restack nowhere' => ['{"op":"restack","id":"a","to":"top"}', 'A restack goes to "front" or "back".'];
        yield 'a restack without its direction' => ['{"op":"restack","id":"a"}', 'A restack goes to "front" or "back".'];
    }

    #[DataProvider('invalidOperations')]
    public function testAnInvalidOperationIsRefused(string $json, string $message): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Operations()->decode($json);
    }

    public function testAMoveAcrossTheWholeBoardIsRead(): void
    {
        $operation = new Operations()->decode('{"op":"move","ids":["a"],"dx":20000000,"dy":-20000000}');

        self::assertEquals(new Move(['a'], 20_000_000, -20_000_000), $operation);
    }

    public function testTheOperationIsBoundedInBytes(): void
    {
        $json = '{"op":"clear"}';
        new Operations(new Limits(maxOperationBytes: \strlen($json)))->decode($json);

        $this->expectExceptionObject(InvalidWhiteboard::because('An operation has at most 13 bytes.'));

        new Operations(new Limits(maxOperationBytes: \strlen($json) - 1))->decode($json);
    }

    public function testTheIdsAreBoundedByTheElementsOfABoard(): void
    {
        $operations = new Operations(new Limits(maxElements: 2));
        self::assertEquals(new Erase(['a', 'b']), $operations->decode('{"op":"erase","ids":["a","b"]}'));

        $this->expectExceptionObject(InvalidWhiteboard::because('The ids of an operation are a list of at most 2 strings.'));

        $operations->decode('{"op":"erase","ids":["a","b","c"]}');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function operationsPastTheLimits(): iterable
    {
        yield 'a stroke too wide' => ['{"op":"draw","stroke":{"id":"s","kind":"freehand","points":[[0,0]],"width":3}}'];
        yield 'a card too far' => ['{"op":"place","node":{"id":"c","type":"text","text":"","x":11,"y":0,"width":0,"height":0}}'];
        yield 'a card update too long' => ['{"op":"update-node","node":{"id":"c","type":"text","text":"abcd","x":0,"y":0,"width":0,"height":0}}'];
        yield 'a connection too long' => ['{"op":"connect","edge":{"id":"f","fromNode":"a","toNode":"b","label":"abcd"}}'];
        yield 'an edge update too long' => ['{"op":"update-edge","edge":{"id":"f","fromNode":"a","toNode":"b","label":"abcd"}}'];
    }

    #[DataProvider('operationsPastTheLimits')]
    public function testAnOperationPastTheLimitsIsRefusedBeforeItApplies(string $json): void
    {
        $this->expectException(InvalidWhiteboard::class);

        new Operations(new Limits(maxTextBytes: 3, maxCoordinate: 10, maxStrokeWidth: 2))->decode($json);
    }

    public function testAnEmptyObjectOfAnotherApplicationIsKept(): void
    {
        $operation = new Operations()->decode('{"op":"place","node":{"id":"c","type":"text","text":"","x":0,"y":0,"width":0,"height":0,"app:data":{}}}');

        self::assertInstanceOf(PlaceNode::class, $operation);
        self::assertEquals(new stdClass(), $operation->node->extra['app:data']);
    }

    private function text(?Node $node): string
    {
        self::assertInstanceOf(TextNode::class, $node);

        return $node->text;
    }
}
