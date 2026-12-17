<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Path;
use Phil\ContentTemplates\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Variables::class)]
#[CoversClass(Path::class)]
#[CoversClass(InvalidTemplate::class)]
final class VariablesTest extends TestCase
{
    public function testTheStandardSet(): void
    {
        $variables = Variables::standard();

        self::assertSame(['today', 'now', 'author.name', 'parent.title'], array_keys($variables->all()));
        self::assertTrue($variables->has('today'));
        self::assertTrue($variables->has('author.name'));
        self::assertFalse($variables->has('author'));
        self::assertFalse($variables->has('author.email'));
        self::assertSame('The name of the person who uses the template.', $variables->all()['author.name']);
    }

    public function testNone(): void
    {
        self::assertSame([], Variables::none()->all());
        self::assertFalse(Variables::none()->has('today'));
    }

    public function testWithAddsAndKeepsTheOriginal(): void
    {
        $none = Variables::none();
        $one = $none->with('ticket.subject', '  The subject  ');

        self::assertSame([], $none->all());
        self::assertSame(['ticket.subject' => 'The subject'], $one->all());
        self::assertSame(['ticket.subject' => 'The subject', 'ticket.queue' => 'Q'], $one->with('ticket.queue', 'Q')->all());
        self::assertTrue(Variables::none()->with('a.b.c.d', '')->has('a.b.c.d'));
    }

    public function testClaims(): void
    {
        $variables = Variables::none()->with('author.name', '')->with('site', '');

        self::assertTrue($variables->claims('author'));
        self::assertTrue($variables->claims('site'));
        self::assertFalse($variables->claims('auth'));
        self::assertFalse($variables->claims('name'));
        self::assertFalse($variables->claims('sites'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'five names' => ['a.b.c.d.e'];
        yield 'upper case' => ['Author'];
        yield 'trailing dot' => ['a.'];
        yield 'name too long' => ['a'.str_repeat('b', 64)];
        yield 'new line' => ["a\n"];
        yield 'leading text' => ['x a'];
    }

    #[DataProvider('refusedPaths')]
    public function testARefusedPathThrows(string $path): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The variable "%s" is not 1 to 4 names joined by dots.', $path));

        Variables::none()->with($path, '');
    }

    public function testThePathBounds(): void
    {
        self::assertTrue(Path::isValid('a'.str_repeat('b', 63)));
        self::assertTrue(Path::isValid('a.b.c.d'));
        self::assertTrue(Path::isValid('a_1'));
        self::assertFalse(Path::isValid('_a'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function overlaps(): iterable
    {
        yield 'same' => ['author.name', 'author.name'];
        yield 'prefix of a declared one' => ['author', 'author.name'];
        yield 'under a declared one' => ['author.name.first', 'author.name'];
    }

    #[DataProvider('overlaps')]
    public function testAnOverlapThrows(string $path, string $declared): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The variable "%s" overlaps "%s".', $path, $declared));

        Variables::none()->with('site', '')->with($declared, '')->with($path, '');
    }

    public function testNamesThatShareAStartDoNotOverlap(): void
    {
        $variables = Variables::none()->with('author.name', '')->with('authors', '')->with('author.names', '');

        self::assertCount(3, $variables->all());
        self::assertCount(2, Variables::none()->with('authors', '')->with('author', '')->all());
    }

    public function testAtMostSixtyFourVariables(): void
    {
        $variables = Variables::none();

        for ($i = 0; $i < 64; ++$i) {
            $variables = $variables->with('v'.$i, '');
        }

        self::assertCount(64, $variables->all());

        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('A template names at most 64 variables.');

        $variables->with('one_more', '');
    }
}
