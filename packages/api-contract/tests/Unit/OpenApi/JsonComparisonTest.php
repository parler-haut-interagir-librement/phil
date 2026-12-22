<?php

declare(strict_types=1);

namespace Phil\ApiContract\Tests\Unit\OpenApi;

use Phil\ApiContract\OpenApi\JsonComparison;
use Phil\ApiContract\OpenApi\OpenApiDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonComparison::class)]
final class JsonComparisonTest extends TestCase
{
    private JsonComparison $comparison;

    protected function setUp(): void
    {
        $this->comparison = new JsonComparison(OpenApiDocument::fromArray(['components' => ['schemas' => [
            'Venue' => ['properties' => ['rooms' => ['$ref' => '#/components/schemas/Rooms'], 'ranking' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Room']]]],
            'Rooms' => ['type' => 'array', 'x-unordered' => true, 'items' => ['$ref' => '#/components/schemas/Room']],
            'Room' => ['properties' => ['tags' => ['type' => 'array', 'x-unordered' => true]]],
            'Loose' => ['type' => 'array', 'x-unordered' => 'yes'],
        ]]]));
    }

    public function testEqualValuesHaveNoDifference(): void
    {
        self::assertSame([], $this->comparison->differences(['a' => 1, 'b' => [1, 2.5, 'x', null, true]], ['b' => [1.0, 2.5, 'x', null, true], 'a' => 1.0]));
        self::assertSame([], $this->comparison->differences([], []));
        self::assertSame([], $this->comparison->differences('x', 'x'));
        self::assertSame('x-unordered', JsonComparison::UNORDERED);
    }

    public function testEachDifferenceIsAPointer(): void
    {
        self::assertSame([''], $this->comparison->differences(1, '1'));
        self::assertSame([''], $this->comparison->differences('1', 1));
        self::assertSame([''], $this->comparison->differences('1.0', 1.0));
        self::assertSame([''], $this->comparison->differences(1, 2.5));
        self::assertSame([''], $this->comparison->differences(0, false));
        self::assertSame([''], $this->comparison->differences(null, []));
        self::assertSame([''], $this->comparison->differences(['a' => 1], [1]), 'An object is not a list.');
        self::assertSame(['/a~1b', '/d/1', '/d/2', '/c'], $this->comparison->differences(['a/b' => 1, 'd' => [1, 2, 3]], ['a/b' => 2, 'c' => 3, 'd' => [1, 3]]));
        self::assertSame(['/1', '/2'], $this->comparison->differences([1], [1, 2, 3]), 'An item added at the end is a difference too.');
        self::assertSame(['/0', '/1'], $this->comparison->differences(['a', 'b'], ['b', 'a']), 'A collection is ordered unless its schema says otherwise.');
    }

    public function testAnUnorderedCollectionIsAMultiset(): void
    {
        $venue = ['$ref' => '#/components/schemas/Venue'];
        $rooms = [['name' => 'A', 'seats' => 10, 'tags' => ['quiet', 'lit']], ['name' => 'B', 'seats' => 20]];
        $reordered = [['seats' => 20, 'name' => 'B'], ['name' => 'A', 'seats' => 10.0, 'tags' => ['lit', 'quiet']]];

        self::assertSame([], $this->comparison->differences(['rooms' => $rooms], ['rooms' => $reordered], $venue));
        self::assertSame(['/rooms'], $this->comparison->differences(['rooms' => $rooms], ['rooms' => [$rooms[0], ['name' => 'B', 'seats' => 25]]], $venue), 'A changed capacity stays visible.');
        self::assertSame(['/rooms'], $this->comparison->differences(['rooms' => $rooms], ['rooms' => [$rooms[1]]], $venue));
        self::assertSame(['/rooms'], $this->comparison->differences(['rooms' => [$rooms[1]]], ['rooms' => $rooms], $venue), 'An item added is a difference.');
        self::assertSame(['/rooms'], $this->comparison->differences(['rooms' => [$rooms[0], $rooms[0]]], ['rooms' => [$rooms[0], $rooms[1]]], $venue), 'Each item is matched once.');
        self::assertSame(['/rooms'], $this->comparison->differences(['rooms' => [$rooms[0], $rooms[1]]], ['rooms' => [$rooms[0], $rooms[0]]], $venue));
        self::assertSame(['/ranking/0/name', '/ranking/0/seats', '/ranking/0/tags', '/ranking/1/name', '/ranking/1/seats', '/ranking/1/tags'], $this->comparison->differences(['ranking' => $rooms], ['ranking' => array_reverse($rooms)], $venue), 'A ranking keeps its order.');
        self::assertSame([], $this->comparison->differences(['ranking' => [['tags' => ['a', 'b']]]], ['ranking' => [['tags' => ['b', 'a']]]], $venue), 'The schema of an item is followed.');
        self::assertSame(['/0', '/1'], $this->comparison->differences(['a', 'b'], ['b', 'a'], ['$ref' => '#/components/schemas/Loose']), 'Only true marks a collection without order.');
        self::assertSame(['/0', '/1'], $this->comparison->differences(['a', 'b'], ['b', 'a'], ['$ref' => '#/missing']));
    }
}
