<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Phil\TranslationUi\Infrastructure\Http\LocalPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalPath::class)]
final class LocalPathTest extends TestCase
{
    #[DataProvider('paths')]
    public function testOnlyAPageOfThisSiteIsGoneBackTo(string $path, bool $isKept): void
    {
        self::assertSame($isKept ? $path : '', LocalPath::of($path));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function paths(): iterable
    {
        yield 'the home page' => ['/', true];
        yield 'a page' => ['/fr/articles?page=1000000&x=%20#p1', true];
        yield 'nothing' => ['', false];
        yield 'another site' => ['//evil.example/', false];
        yield 'another site, with a backslash' => ['/\\evil.example', false];
        yield 'a backslash further' => ['/a\\b', false];
        yield 'an address' => ['https://evil.example/', false];
        yield 'a script' => ['javascript:alert(1)', false];
        yield 'a tab' => ["/\t/evil.example", false];
        yield 'a line break' => ["/a\nb", false];
        yield 'a last line break' => ["/a\n", false];
        yield 'a space' => ['/a b', false];
        yield 'a null character' => ["/a\0", false];
        yield 'a delete character' => ["/a\x7F", false];
        yield 'relative' => ['a/b', false];
        yield 'as long as accepted' => ['/'.str_repeat('a', 1999), true];
        yield 'too long' => ['/'.str_repeat('a', 2000), false];
    }
}
