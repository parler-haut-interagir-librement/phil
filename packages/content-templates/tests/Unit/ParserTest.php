<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Path;
use Phil\ContentTemplates\Syntax\Block;
use Phil\ContentTemplates\Syntax\Frame;
use Phil\ContentTemplates\Syntax\Parser;
use Phil\ContentTemplates\Syntax\Text;
use Phil\ContentTemplates\Syntax\Value;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Parser::class)]
#[CoversClass(Text::class)]
#[CoversClass(Value::class)]
#[CoversClass(Block::class)]
#[CoversClass(Frame::class)]
#[CoversClass(Path::class)]
#[CoversClass(InvalidSyntax::class)]
final class ParserTest extends TestCase
{
    public function testTextAlone(): void
    {
        self::assertEquals([new Text("Hello\n")], Parser::parse("Hello\n"));
        self::assertSame([], Parser::parse(''));
    }

    public function testValuesAndLiterals(): void
    {
        self::assertEquals(
            [new Text('Hi '), new Value('name', 1), new Text(", {{ x on\n"), new Value('author.name', 2), new Text('.')],
            Parser::parse("Hi {{name}}, {{ \"{{ x\" }} on\n{{   author.name\t}}."),
        );
    }

    public function testALiteralAloneOnItsLineKeepsTheLine(): void
    {
        self::assertEquals([new Text("a\n{{\nb")], Parser::parse("a\n{{ \"{{\" }}\nb"));
    }

    public function testBlocks(): void
    {
        self::assertEquals(
            [
                new Text('A '),
                new Block('if', 'place', 1, [new Value('place', 1)], [new Text('remote')]),
                new Text(' B '),
                new Block('unless', 'x', 1, [new Text('no x')], []),
                new Text(' '),
                new Block('each', 'rows', 1, [new Value('cell', 1)], []),
            ],
            Parser::parse('A {{#if place}}{{place}}{{else}}remote{{/if}} B {{#unless x}}no x{{/unless}} {{#each  rows}}{{cell}}{{/each}}'),
        );
    }

    public function testABlockAloneOnItsLineTakesTheLine(): void
    {
        $body = "- time\n  {{#if place}}  \n- place\n\t{{/if}}\r\n- agenda\n";

        self::assertEquals(
            [new Text("- time\n"), new Block('if', 'place', 2, [new Text("- place\n")], []), new Text("- agenda\n")],
            Parser::parse($body),
        );
    }

    public function testConsecutiveBlocksOnTheirLines(): void
    {
        $body = "{{#if a}}\nA\n{{else}}\nB\n{{/if}}\n{{#if c}}\nC\n{{/if}}";

        self::assertEquals(
            [new Block('if', 'a', 1, [new Text("A\n")], [new Text("B\n")]), new Block('if', 'c', 6, [new Text("C\n")], [])],
            Parser::parse($body),
        );
    }

    public function testABlockSharingItsLineKeepsIt(): void
    {
        self::assertEquals(
            [new Text("x {{\n"), new Block('if', 'a', 2, [], []), new Text(' y')],
            Parser::parse("x {{ \"{{\" }}\n{{#if a}}\n{{/if}} y"),
        );
        self::assertEquals(
            [new Text('a '), new Block('if', 'a', 1, [new Text("\nb\n")], [])],
            Parser::parse("a {{#if a}}\nb\n{{/if}}\n"),
        );
        self::assertEquals(
            [new Block('if', 'a', 1, [new Text(" b\n")], [])],
            Parser::parse("{{#if a}} b\n{{/if}}"),
        );
    }

    public function testABlockAfterAValueOnItsLineKeepsTheLine(): void
    {
        self::assertEquals(
            [new Value('a', 1), new Text(' '), new Block('if', 'b', 1, [new Text("\nx\n")], [])],
            Parser::parse("{{ a }} {{#if b}}\nx\n  {{/if}}"),
        );
    }

    public function testABlockClosingTheBodyTakesItsBlanks(): void
    {
        self::assertEquals([new Block('if', 'a', 1, [new Text("b\n")], [])], Parser::parse("{{#if a}}\nb\n  {{/if}}"));
        self::assertEquals([new Block('if', 'a', 1, [new Text("b\n")], []), new Text(' c')], Parser::parse("{{#if a}}\nb\n{{/if}} c"));
    }

    public function testABlockAtTheStartOrEndWithoutLineBreak(): void
    {
        self::assertEquals([new Block('if', 'a', 1, [new Text('x')], []), new Text('  ')], Parser::parse("  {{#if a}}\nx{{/if}}  "));
        self::assertEquals([new Text('x '), new Block('if', 'a', 1, [], [])], Parser::parse('x {{#if a}}{{/if}}'));
    }

    public function testLineNumbers(): void
    {
        $nodes = Parser::parse("one\ntwo {{ a }}\n\n{{#each r}}\n{{ b }}\n{{/each}}");

        self::assertInstanceOf(Value::class, $nodes[1]);
        self::assertSame(2, $nodes[1]->line);
        self::assertInstanceOf(Block::class, $nodes[3]);
        self::assertSame(4, $nodes[3]->line);
        self::assertInstanceOf(Value::class, $nodes[3]->body[0]);
        self::assertSame(5, $nodes[3]->body[0]->line);
    }

    public function testEightNestedBlocks(): void
    {
        $body = str_repeat('{{#if a}}', 8).'x'.str_repeat('{{/if}}', 8);

        self::assertCount(1, Parser::parse($body));
    }

    public function testOneThousandTags(): void
    {
        self::assertCount(1_000, array_filter(Parser::parse(str_repeat('{{a}} ', 1_000)), static fn (object $n): bool => $n instanceof Value));
    }

    public function testTheLargestBody(): void
    {
        self::assertCount(1, Parser::parse(str_repeat('a', 65_536)));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refused(): iterable
    {
        yield 'too long' => [str_repeat('a', 65_537), 1, 'the body is longer than 64 KiB or is not UTF-8'];
        yield 'not UTF-8' => ["a\xFF", 1, 'the body is longer than 64 KiB or is not UTF-8'];
        yield 'control character' => ["a\nb\n\x07", 3, 'the body holds a control character'];
        yield 'form feed' => ["\x0C", 1, 'the body holds a control character'];
        yield 'delete' => ["\x7F", 1, 'the body holds a control character'];
        yield 'escape' => ["\x1B", 1, 'the body holds a control character'];
        yield 'nul' => ["\x00", 1, 'the body holds a control character'];
        yield 'unclosed tag' => ["a\n{{ name", 2, 'a tag opened by "{{" is never closed by "}}"'];
        yield 'more than 1 000 tags' => [str_repeat("{{a}}\n", 1_001), 1_001, 'the body holds more than 1 000 tags'];
        yield 'unknown tag' => ['{{ name | upper }}', 1, '"{{name | upper}}" is not a field, a variable, a block or a quoted text'];
        yield 'long unknown tag' => ['{{'.str_repeat('é', 50).'}}', 1, '"{{'.str_repeat('é', 39).'…}}" is not a field, a variable, a block or a quoted text'];
        yield 'empty tag' => ['{{}}', 1, '"{{}}" is not a field, a variable, a block or a quoted text'];
        yield 'block without path' => ['{{#if}}{{/if}}', 1, '"{{#if}}" is not a field, a variable, a block or a quoted text'];
        yield 'unknown block' => ['{{#with a}}', 1, '"{{#with a}}" is not a field, a variable, a block or a quoted text'];
        yield 'closing with a path' => ['{{#if a}}{{/if a}}', 1, '"{{/if a}}" is not a field, a variable, a block or a quoted text'];
        yield 'literal with a quote' => ['{{ "a"b" }}', 1, '"{{"a"b"}}" is not a field, a variable, a block or a quoted text'];
        yield 'literal across lines' => ["{{ \"a\nb\" }}", 1, "\"{{\"a\nb\"}}\" is not a field, a variable, a block or a quoted text"];
        yield 'else outside a block' => ["a\n{{else}}", 2, '"{{else}}" stands outside a block'];
        yield 'second else' => ["{{#if a}}\n{{else}}\n{{else}}\n{{/if}}", 3, 'a block holds a second "{{else}}"'];
        yield 'closes nothing' => ["\n{{/each}}", 2, '"{{/each}}" closes no block'];
        yield 'closes another block' => ["{{#if a}}\n{{/each}}", 2, '"{{/each}}" closes the "{{#if}}" of line 1'];
        yield 'never closed' => ["\n{{#each rows}}\n{{#if a}}{{/if}}", 2, '"{{#each rows}}" is never closed'];
        yield 'nine nested blocks' => [str_repeat("{{#if a}}\n", 9).str_repeat("{{/if}}\n", 9), 9, 'blocks nest deeper than 8'];
        yield 'upper-case name' => ['{{ Name }}', 1, '"{{Name}}" is not'];
        yield 'closing after a name' => ['{{#if a}}{{ a/if }}', 1, '"{{a/if}}" is not'];
        yield 'braces before a tag' => ['a {}} {{ a', 1, 'a tag opened by "{{" is never closed by "}}"'];
    }

    #[DataProvider('refused')]
    public function testARefusedBodyThrowsWithItsLine(string $body, int $line, string $message): void
    {
        try {
            Parser::parse($body);
            self::fail('The body was read.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame($line, $invalidSyntax->bodyLine);
            self::assertStringContainsString(\sprintf('Line %d: %s', $line, $message), $invalidSyntax->getMessage());
        }
    }

    public function testTheMessageOfASyntaxError(): void
    {
        $this->expectException(InvalidSyntax::class);
        $this->expectExceptionMessageIsOrContains('Line 1: "{{/if}}" closes no block.');

        Parser::parse('{{/if}}');
    }
}
