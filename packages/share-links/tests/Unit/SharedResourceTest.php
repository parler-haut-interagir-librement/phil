<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\SharedResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SharedResource::class)]
#[CoversClass(InvalidShareLink::class)]
final class SharedResourceTest extends TestCase
{
    public function testItKeepsItsTypeAndId(): void
    {
        $resource = new SharedResource('document', 'Guide de l’été 2027');

        self::assertSame('document', $resource->type);
        self::assertSame('Guide de l’été 2027', $resource->id);
    }

    public function testTheLongestTypeAndIdAreAccepted(): void
    {
        $resource = new SharedResource('a'.str_repeat('b', 63), str_repeat('é', 255));

        self::assertSame(64, \strlen($resource->type));
        self::assertSame(str_repeat('é', 255), $resource->id);
    }

    public function testTwoResourcesAreEqualByTypeAndId(): void
    {
        $resource = new SharedResource('document', '42');

        self::assertTrue($resource->equals(new SharedResource('document', '42')));
        self::assertFalse($resource->equals(new SharedResource('document', '43')));
        self::assertFalse($resource->equals(new SharedResource('dashboard', '42')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'capital' => ['Document'];
        yield 'starts with a digit' => ['1document'];
        yield 'space' => ['press kit'];
        yield 'too long' => ['a'.str_repeat('b', 64)];
        yield 'trailing new line' => ["document\n"];
    }

    #[DataProvider('invalidTypes')]
    public function testItRefusesAnInvalidType(string $type): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: a resource type is a lowercase name of at most 64 characters.');

        new SharedResource($type, '42');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'control character' => ["4\x002"];
        yield 'delete' => ["42\x7F"];
        yield 'trailing new line' => ["42\n"];
        yield 'not UTF-8' => ["\xC3\x28"];
    }

    #[DataProvider('invalidIds')]
    public function testItRefusesAnInvalidId(string $id): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: a resource identifier holds 1 to 255 printable characters.');

        new SharedResource('document', $id);
    }
}
