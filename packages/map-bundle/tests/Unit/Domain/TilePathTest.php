<?php

declare(strict_types=1);

namespace Phil\MapBundle\Tests\Unit\Domain;

use Phil\MapBundle\Domain\Exception\InvalidMap;
use Phil\MapBundle\Domain\ValueObject\TilePath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TilePath::class)]
#[CoversClass(InvalidMap::class)]
final class TilePathTest extends TestCase
{
    public function testATileIsThePathWithItsNumbers(): void
    {
        $path = TilePath::of('/osm/{z}/{x}/{y}.png?style=light');

        self::assertSame('/osm/3/7/0.png?style=light', $path->path(3, 7, 0));
        self::assertSame('/osm/{z}/{x}/{y}.png?style=light', $path->template);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function accepted(): iterable
    {
        yield 'a path from the root' => ['/{z}/{x}/{y}.png'];
        yield 'a path under the base' => ['tiles/{z}/{x}/{y}.png'];
        yield 'a colon after the first segment' => ['/a:b/{z}/{x}/{y}.png'];
        yield 'escapes and sub-delimiters' => ["/t%C3%A9/!\$&'()*+,;=@~_-/{z}/{x}/{y}"];
        yield 'a query with a colon and a slash' => ['{z}/{x}/{y}?a=b:c/d'];
        yield 'dots inside a segment' => ['/a..b/.c/{z}/{x}/{y}.png'];
        yield 'a dot segment in the query only' => ['/{z}/{x}/{y}?/../x'];
        yield 'the longest' => ['/{z}/{x}/{y}'.str_repeat('a', 2048 - 12)];
    }

    #[DataProvider('accepted')]
    public function testAnAcceptedPath(string $template): void
    {
        self::assertSame($template, TilePath::of($template)->template);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no z' => ['/{x}/{y}.png', 'has no "{z}"'];
        yield 'no x' => ['/{z}/{y}.png', 'has no "{x}"'];
        yield 'no y' => ['/{z}/{x}.png', 'has no "{y}"'];
        yield 'too long' => ['/{z}/{x}/{y}'.str_repeat('a', 2048 - 11), 'characters at most'];
        yield 'an address' => ['https://elsewhere.example/{z}/{x}/{y}.png', 'names a scheme'];
        yield 'another scheme' => ['javascript:{z}/{x}/{y}', 'names a scheme'];
        yield 'a host' => ['//elsewhere.example/{z}/{x}/{y}.png', 'names a host'];
        yield 'a host with credentials' => ['//user:secret@elsewhere.example/{z}/{x}/{y}', 'names a host'];
        yield 'a backslash' => ['\\\\elsewhere.example/{z}/{x}/{y}', 'a character'];
        yield 'a fragment' => ['/{z}/{x}/{y}.png#a', 'a character'];
        yield 'a space' => ['/{z}/{x}/{y} .png', 'a character'];
        yield 'a line break' => ["/{z}/{x}/{y}.png\n", 'a character'];
        yield 'a letter outside ASCII' => ['/té/{z}/{x}/{y}', 'a character'];
        yield 'another placeholder' => ['/{s}/{z}/{x}/{y}', 'a character'];
        yield 'a lone percent' => ['/%/{z}/{x}/{y}', 'a character'];
        yield 'a percent without two hex digits' => ['/%2g/{z}/{x}/{y}', 'a character'];
        yield 'a parent segment' => ['/../{z}/{x}/{y}', 'dot segment'];
        yield 'a current segment' => ['./{z}/{x}/{y}', 'dot segment'];
        yield 'an escaped parent segment' => ['/%2e%2E/{z}/{x}/{y}', 'dot segment'];
        yield 'a half-escaped parent segment' => ['/a/.%2e/{z}/{x}/{y}', 'dot segment'];
        yield 'a last parent segment' => ['/{z}/{x}/{y}/..', 'dot segment'];
    }

    #[DataProvider('refused')]
    public function testARefusedPath(string $template, string $message): void
    {
        $this->expectException(InvalidMap::class);
        $this->expectExceptionMessageIsOrContains($message);

        TilePath::of($template);
    }
}
