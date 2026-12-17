<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Syntax\Parser;
use Phil\ContentTemplates\Syntax\UjoBlock;
use Phil\ContentTemplates\Syntax\UjoDocument;
use Phil\ContentTemplates\Syntax\UjoParser;
use Phil\ContentTemplates\Syntax\UjoText;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplates\UjoBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UjoParser::class)]
#[CoversClass(UjoDocument::class)]
#[CoversClass(UjoBlock::class)]
#[CoversClass(UjoText::class)]
#[CoversClass(UjoBudget::class)]
#[CoversClass(Template::class)]
#[CoversClass(TemplateRenderer::class)]
#[CoversClass(InvalidSyntax::class)]
final class UjoTemplateTest extends TestCase
{
    private TemplateRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new TemplateRenderer(new MockClock('2026-12-16 10:00:00', 'UTC'));
    }

    public function testARepeatedAndAConditionalBlock(): void
    {
        $template = $this->minutes();
        $filled = $this->renderer->render($template, [
            'place' => '<Room & 2>',
            'decisions' => [['decision' => 'Buy', 'owner' => 'Ana'], ['decision' => 'Sell', 'owner' => '']],
        ]);

        self::assertSame(Format::Ujo, $filled->format);
        self::assertSame([
            'blocks' => [
                ['id' => 'h', 'type' => 'header', 'data' => ['text' => 'Minutes of 2026-12-16', 'level' => 2]],
                ['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => 'Place: &lt;Room &amp; 2&gt;'], 'tunes' => ['alignment' => ['alignment' => 'left']]],
                ['id' => 'd-1', 'type' => 'toggle', 'data' => ['text' => '<b>Buy</b>', 'items' => ['Ana', true, null], 'blocks' => [['id' => 'n-1', 'type' => 'paragraph', 'data' => ['text' => 'by Ana']]]]],
                ['id' => 'd-2', 'type' => 'toggle', 'data' => ['text' => '<b>Sell</b>', 'items' => ['', true, null], 'blocks' => []]],
            ],
            'version' => '2.31.7',
        ], json_decode($filled->text, true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('template', $filled->text);
        self::assertStringContainsString('"data":{}', $this->renderer->render($template)->text);
    }

    public function testBlocksLeftOutWithoutValues(): void
    {
        self::assertSame(
            '{"blocks":[{"id":"h","type":"header","data":{"text":"Minutes of 2026-12-16","level":2}},{"id":"e","type":"delimiter","data":{}}],"version":"2.31.7"}',
            $this->renderer->render($this->minutes())->text,
        );
    }

    public function testThePreviewWritesTheLabels(): void
    {
        self::assertSame(
            '{"blocks":[{"id":"h","type":"header","data":{"text":"Minutes of 2026-12-16","level":2}},'
            .'{"id":"p","type":"paragraph","data":{"text":"Place: [Place]"},"tunes":{"alignment":{"alignment":"left"}}},'
            .'{"id":"d-1","type":"toggle","data":{"text":"<b>[Decision]</b>","items":["[Owner]",true,null],"blocks":[{"id":"n-1","type":"paragraph","data":{"text":"by [Owner]"}}]}}],'
            .'"version":"2.31.7"}',
            $this->renderer->preview($this->minutes())->text,
        );
    }

    public function testAConditionInsideTwoRepetitionsSeesTheRowsOfBoth(): void
    {
        $body = $this->ujo([
            $this->block('g', 'list', ['items' => [
                $this->block('i', 'list', ['items' => [$this->block('c', 'paragraph', ['text' => '{{ o }} → {{ a }}'], ['if' => 'a'])]], ['each' => 'inner']),
            ]], ['each' => 'outer']),
        ]);
        $template = Template::of('n', 'N', Purpose::Content, $body, [
            Field::rows('outer', 'Outer', [Field::text('o', 'O')]),
            Field::rows('inner', 'Inner', [Field::text('a', 'A')]),
        ], format: Format::Ujo);

        self::assertSame(
            '{"blocks":[{"id":"g-1","type":"list","data":{"items":[{"id":"i-1-1","type":"list","data":{"items":[{"id":"c-1-1","type":"paragraph","data":{"text":"é → x"}}]}}]}}]}',
            $this->renderer->render($template, ['outer' => [['o' => 'é']], 'inner' => [['a' => 'x']]])->text,
        );
    }

    public function testNestedRepetitionsNameTheirCopiesByEveryRow(): void
    {
        $body = $this->ujo([
            $this->block('g', 'list', ['items' => [$this->block('i', 'paragraph', ['text' => '{{ a }}', 'note' => ['deep' => '{{ a }}!']], ['each' => 'inner'])]], ['each' => 'outer']),
        ]);
        $template = Template::of('n', 'N', Purpose::Content, $body, [
            Field::rows('outer', 'Outer', [Field::text('o', 'O')]),
            Field::rows('inner', 'Inner', [Field::text('a', 'A')]),
        ], format: Format::Ujo);

        $item = static fn (string $id, string $a): string => \sprintf('{"id":"%s","type":"paragraph","data":{"text":"%s","note":{"deep":"%2$s!"}}}', $id, $a);
        self::assertSame(
            '{"blocks":[{"id":"g-1","type":"list","data":{"items":['.$item('i-1-1', 'x').','.$item('i-1-2', 'y').']}},'
            .'{"id":"g-2","type":"list","data":{"items":['.$item('i-2-1', 'x').','.$item('i-2-2', 'y').']}}]}',
            $this->renderer->render($template, ['outer' => [['o' => '1'], ['o' => '2']], 'inner' => [['a' => 'x'], ['a' => 'y']]])->text,
        );
    }

    public function testABlockOutsideAListIsWrittenOnce(): void
    {
        $body = $this->ujo([$this->block('c', 'columns', ['main' => $this->block('m', 'paragraph', ['text' => '{{ a }}'])], ['each' => 'rows'])]);
        $template = Template::of('o', 'O', Purpose::Content, $body, [Field::rows('rows', 'Rows', [Field::text('a', 'A')])], format: Format::Ujo);

        self::assertSame(
            '{"blocks":[{"id":"c-1","type":"columns","data":{"main":{"id":"m-1","type":"paragraph","data":{"text":"x"}}}}]}',
            $this->renderer->render($template, ['rows' => [['a' => 'x']]])->text,
        );
    }

    public function testAnUnlessBlock(): void
    {
        $body = $this->ujo([$this->block('a', 'paragraph', ['text' => 'none'], ['unless' => 'note'])]);
        $template = Template::of('u', 'U', Purpose::Content, $body, [Field::text('note', 'Note')], format: Format::Ujo);

        self::assertSame('{"blocks":[{"id":"a","type":"paragraph","data":{"text":"none"}}]}', $this->renderer->render($template)->text);
        self::assertSame('{"blocks":[]}', $this->renderer->render($template, ['note' => 'x'])->text);
    }

    public function testAConditionOnRowsAndOnAColumn(): void
    {
        $body = $this->ujo([
            $this->block('a', 'header', ['text' => 'Decisions'], ['if' => 'rows']),
            $this->block('r', 'paragraph', ['items' => [$this->block('o', 'paragraph', ['text' => '{{ owner }}'], ['if' => 'owner'])]], ['each' => 'rows']),
        ]);
        $template = Template::of('c', 'C', Purpose::Content, $body, [Field::rows('rows', 'Rows', [Field::text('owner', 'Owner')])], format: Format::Ujo);
        $filled = $this->renderer->render($template, ['rows' => [['owner' => 'Ana'], ['owner' => ' ']]])->text;

        self::assertSame(
            '{"blocks":[{"id":"a","type":"header","data":{"text":"Decisions"}},{"id":"r-1","type":"paragraph","data":{"items":[{"id":"o-1","type":"paragraph","data":{"text":"Ana"}}]}},{"id":"r-2","type":"paragraph","data":{"items":[]}}]}',
            $filled,
        );
    }

    public function testTheBlocksOfADocumentAreBounded(): void
    {
        $body = $this->ujo([
            $this->block('a', 'list', ['items' => [$this->block('b', 'paragraph', [], ['each' => 'inner'])]], ['each' => 'outer']),
        ]);
        $template = Template::of('b', 'B', Purpose::Content, $body, [
            Field::rows('outer', 'Outer', [Field::text('o', 'O')]),
            Field::rows('inner', 'Inner', [Field::text('i', 'I')]),
        ], format: Format::Ujo);

        // 20 outer and 499 inner rows: 10 000 blocks exactly.
        $filled = $this->renderer->render($template, ['outer' => array_fill(0, 20, ['o' => 'x']), 'inner' => array_fill(0, 499, ['i' => 'x'])]);
        self::assertSame(10_000, substr_count($filled->text, '"type"'));

        $this->expectExceptionObject(InvalidFill::because('the filled document would hold more than 10 000 blocks'));
        $this->renderer->render($template, ['outer' => array_fill(0, 20, ['o' => 'x']), 'inner' => array_fill(0, 500, ['i' => 'x'])]);
    }

    public function testTheTextOfADocumentIsBoundedAsItIsWritten(): void
    {
        $budget = new UjoBudget();
        self::assertSame('abc', $budget->text('abc'));
        $budget->text(str_repeat('x', TemplateRenderer::MAX_OUTPUT_BYTES - 3));

        $this->expectExceptionObject(InvalidFill::because('the filled text would be longer than 1 MiB'));
        $budget->text('y');
    }

    public function testALongDocumentIsRefused(): void
    {
        $body = $this->ujo([$this->block('a', 'paragraph', ['text' => '{{ a }}{{ a }}'], ['each' => 'rows'])]);
        $template = Template::of('l', 'L', Purpose::Content, $body, [Field::rows('rows', 'Rows', [Field::text('a', 'A')])], format: Format::Ujo);

        $this->expectExceptionObject(InvalidFill::because('the filled text would be longer than 1 MiB'));
        $this->renderer->render($template, ['rows' => array_fill(0, 60, ['a' => str_repeat('é', 5_000)])]);
    }

    public function testTheParsedDocument(): void
    {
        $document = UjoParser::parse('{"blocks":[{"id":"a","type":"paragraph","data":{"text":"x {{ y }}","n":3},"tunes":{"template":{"if":"y"},"anchor":{"anchor":"k"}}}]}');

        self::assertNull($document->version);
        self::assertCount(1, $document->blocks);
        $block = $document->blocks[0];
        self::assertSame(['a', 'paragraph', 'if', 'y'], [$block->id, $block->type, $block->kind, $block->path]);
        self::assertSame(['anchor' => ['anchor' => 'k']], $block->tunes);
        self::assertInstanceOf(UjoText::class, $block->data['text']);
        self::assertEquals(Parser::parse('x {{ y }}'), $block->data['text']->nodes);
        self::assertSame(3, $block->data['n']);

        $plain = UjoParser::parse('{"time":1,"blocks":[{"id":"b","type":"delimiter","data":[]}],"version":"2"}');
        self::assertSame('2', $plain->version);
        self::assertSame([null, '', []], [$plain->blocks[0]->kind, $plain->blocks[0]->path, $plain->blocks[0]->tunes]);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refused(): iterable
    {
        $long = str_repeat('a', 61);

        yield 'not JSON' => ['{', 1, 'the body is not a UJO document: syntax error'];
        yield 'too deep' => [str_repeat('[', 40).str_repeat(']', 40), 1, 'the body is not a UJO document: maximum stack depth exceeded'];
        yield 'a list' => ['[]', 1, 'the body is not a UJO document: an object of "blocks", "time" and "version"'];
        yield 'a text' => ['"x"', 1, 'the body is not a UJO document: an object of "blocks", "time" and "version"'];
        yield 'another key' => ['{"blocks":[],"meta":1}', 1, 'the body is not a UJO document: an object of "blocks", "time" and "version"'];
        yield 'no blocks' => ['{"time":1}', 1, 'the body is not a UJO document: "blocks" is a list, "version" a text'];
        yield 'blocks not a list' => ['{"blocks":{"a":1}}', 1, 'the body is not a UJO document: "blocks" is a list, "version" a text'];
        yield 'version not a text' => ['{"blocks":[],"version":2}', 1, 'the body is not a UJO document: "blocks" is a list, "version" a text'];
        yield 'not a block' => ['{"blocks":[{"id":"a","type":"p"}]}', 1, 'blocks.0 is not a block of "id", "type", "data" and "tunes"'];
        yield 'block with another key' => ['{"blocks":[{"id":"a","type":"p","data":{},"x":1}]}', 1, 'blocks.0 is not a block of "id", "type", "data" and "tunes"'];
        yield 'tunes not an object' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":3}]}', 1, 'blocks.0 is not a block of "id", "type", "data" and "tunes"'];
        yield 'id not a text' => ['{"blocks":[{"id":1,"type":"p","data":{}}]}', 1, 'blocks.0 is not a block of "id", "type", "data" and "tunes"'];
        yield 'type not a text' => ['{"blocks":[{"id":"a","type":1,"data":{}}]}', 1, 'blocks.0 is not a block of "id", "type", "data" and "tunes"'];
        yield 'bad identifier' => ['{"blocks":[{"id":"a b","type":"p","data":{}}]}', 1, 'blocks.0 has an identifier that is not 1 to 64 letters, digits, "_" or "-", or a type that does not start with a letter'];
        yield 'bad type' => ['{"blocks":[{"id":"a","type":"1p","data":{}}]}', 1, 'blocks.0 has an identifier that is not 1 to 64 letters, digits, "_" or "-", or a type that does not start with a letter'];
        yield 'identifier twice' => ['{"blocks":[{"id":"a","type":"p","data":{"x":{"id":"a","type":"p","data":{}}}}]}', 1, 'the identifier "a" names two blocks'];
        yield 'unknown directive' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":{"template":{"for":"x"}}}]}', 1, 'the block "a": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}'];
        yield 'two directives' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":{"template":{"if":"x","each":"y"}}}]}', 1, 'the block "a": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}'];
        yield 'directive not a name' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":{"template":{"if":"X"}}}]}', 1, 'the block "a": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}'];
        yield 'directive not a text' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":{"template":{"if":1}}}]}', 1, 'the block "a": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}'];
        yield 'directive a text' => ['{"blocks":[{"id":"a","type":"p","data":{},"tunes":{"template":"x"}}]}', 1, 'the block "a": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}'];
        yield 'directive outside a list' => ['{"blocks":[{"id":"a","type":"p","data":{"x":{"id":"b","type":"p","data":{},"tunes":{"template":{"if":"x"}}}}}]}', 1, 'the block "b": only a block in a list is kept on a condition or repeated'];
        yield 'text out of syntax' => ['{"blocks":[{"id":"a","type":"p","data":{"x":{"y":"1\n{{#if a}}"}}}]}', 2, 'the block "a", data.x.y: "{{#if a}}" is never closed'];
        yield 'copy name taken' => ['{"blocks":[{"id":"a-1","type":"p","data":{}},{"id":"b","type":"p","data":{},"tunes":{"template":{"each":"r"}}}]}', 1, 'the identifier "a-1" ends like the copy of a repeated block, "-" and a number'];
        yield 'no room for row numbers' => ['{"blocks":[{"id":"'.$long.'","type":"p","data":{},"tunes":{"template":{"each":"r"}}}]}', 1, 'the block "'.$long.'": its identifier leaves no room for the row numbers of its repetitions in 64 characters'];
    }

    #[DataProvider('refused')]
    public function testARefusedBody(string $body, int $line, string $why): void
    {
        try {
            UjoParser::parse($body);
            self::fail('The body was read.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame([$line, $why], [$invalidSyntax->bodyLine, $invalidSyntax->why]);
        }
    }

    public function testTheBoundsOfABody(): void
    {
        $sixty = str_repeat('a', 60);
        UjoParser::parse('{"blocks":[{"id":"'.$sixty.'","type":"p","data":{},"tunes":{"template":{"each":"r"}}}]}');
        UjoParser::parse('{"blocks":[{"id":"a-1","type":"p","data":{}}]}');
        UjoParser::parse('{"blocks":[{"id":"a-1b","type":"p","data":{}},{"id":"b","type":"p","data":{},"tunes":{"template":{"each":"r"}}}]}');
        // 32 levels of JSON: the document, its blocks, a block, its data and 27 lists, the innermost empty.
        $deep = '{"blocks":[{"id":"a","type":"p","data":{"x":'.str_repeat('[', 27).str_repeat(']', 27).'}}]}';
        $empty = [];

        for ($level = 1; $level <= 26; ++$level) {
            $empty = [$empty];
        }

        self::assertSame($empty, UjoParser::parse($deep)->blocks[0]->data['x']);

        try {
            UjoParser::parse('{"blocks":[{"id":"a","type":"p","data":{"x":'.str_repeat('[', 28).str_repeat(']', 28).'}}]}');
            self::fail('The body was read.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame('the body is not a UJO document: maximum stack depth exceeded', $invalidSyntax->why);
        }

        $nested = $this->block('z', 'p', [], ['if' => 'x']);

        foreach (range(1, 7) as $level) {
            $nested = $this->block('z'.$level, 'p', ['items' => [$nested]], ['if' => 'x']);
        }

        UjoParser::parse($this->ujo([$nested]));

        $this->expectExceptionObject(InvalidSyntax::at(1, 'the block "z": conditions and repetitions nest deeper than 8'));
        UjoParser::parse($this->ujo([$this->block('top', 'p', ['items' => [$nested]], ['if' => 'x'])]));
    }

    public function testTheSizeOfABody(): void
    {
        $body = '{"blocks":[{"id":"a","type":"p","data":{"t":"';
        $body .= str_repeat('x', Parser::MAX_BYTES - \strlen($body) - 5).'"}}]}';
        self::assertCount(1, UjoParser::parse($body)->blocks);

        $this->expectExceptionObject(InvalidSyntax::at(1, 'the body is longer than 64 KiB or is not UTF-8'));
        UjoParser::parse($body.' ');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<Field>, int, string}>
     */
    public static function undeclared(): iterable
    {
        yield 'a value' => [['text' => 'x {{ nope }}'], [], 1, 'the block "a": "nope" is neither a field nor a variable of the template'];
        yield 'a value on line 2' => [['items' => ["x\n{{ nope }}"]], [], 2, 'the block "a": "nope" is neither a field nor a variable of the template'];
        yield 'rows as a value' => [['text' => '{{ rows }}'], [Field::rows('rows', 'Rows', [Field::text('c', 'C')])], 1, 'the block "a": the rows "rows" are written by "{{#each rows}}", not as a value'];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<Field>          $fields
     */
    #[DataProvider('undeclared')]
    public function testATextNamingWhatIsNotDeclared(array $data, array $fields, int $line, string $why): void
    {
        try {
            Template::of('t', 'T', Purpose::Content, $this->ujo([$this->block('a', 'paragraph', $data)]), $fields, format: Format::Ujo);
            self::fail('The template was built.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame([$line, $why], [$invalidSyntax->bodyLine, $invalidSyntax->why]);
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function directives(): iterable
    {
        yield 'unknown name' => [['if' => 'nope'], 'the block "a": "nope" is neither a field nor a variable of the template'];
        yield 'each on a text' => [['each' => 'note'], 'the block "a": "{{#each note}}" repeats only rows'];
        yield 'each on a variable' => [['each' => 'today'], 'the block "a": "{{#each today}}" repeats only rows'];
    }

    /**
     * @param array<string, string> $directive
     */
    #[DataProvider('directives')]
    public function testARefusedDirective(array $directive, string $why): void
    {
        try {
            Template::of('t', 'T', Purpose::Content, $this->ujo([$this->block('a', 'p', [], $directive)]), [Field::text('note', 'Note')], format: Format::Ujo);
            self::fail('The template was built.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame([1, $why], [$invalidSyntax->bodyLine, $invalidSyntax->why]);
        }
    }

    public function testARepetitionInsideItselfIsRefused(): void
    {
        $body = $this->ujo([$this->block('a', 'p', ['items' => [$this->block('b', 'p', [], ['each' => 'rows'])]], ['each' => 'rows'])]);

        $this->expectExceptionObject(InvalidSyntax::at(1, 'the block "b": "{{#each rows}}" stands inside itself'));
        Template::of('t', 'T', Purpose::Content, $body, [Field::rows('rows', 'Rows', [Field::text('c', 'C')])], format: Format::Ujo);
    }

    public function testAColumnIsNamedOnlyInsideItsRows(): void
    {
        $fields = [Field::rows('rows', 'Rows', [Field::text('c', 'C')])];

        $this->expectExceptionObject(InvalidSyntax::at(1, 'the block "b": "c" is neither a field nor a variable of the template'));
        Template::of('t', 'T', Purpose::Content, $this->ujo([
            $this->block('a', 'p', ['text' => '{{ c }}'], ['each' => 'rows']),
            $this->block('b', 'p', ['text' => '{{ c }}']),
        ]), $fields, format: Format::Ujo);
    }

    public function testEveryBodyOfAUjoTemplateIsADocument(): void
    {
        $template = Template::of('t', 'T', Purpose::Content, ['en' => $this->ujo([]), 'fr' => '{"blocks":[]}'], format: Format::Ujo);

        self::assertInstanceOf(UjoDocument::class, $template->nodes('fr')[0]);
        self::assertSame('{"blocks":[]}', $this->renderer->render($template, locale: 'fr')->text);
    }

    private function minutes(): Template
    {
        $body = $this->ujo([
            $this->block('h', 'header', ['text' => 'Minutes of {{ today }}', 'level' => 2]),
            $this->block('p', 'paragraph', ['text' => 'Place: {{ place }}'], ['if' => 'place'], ['alignment' => ['alignment' => 'left']]),
            $this->block('d', 'toggle', [
                'text' => '<b>{{ decision }}</b>',
                'items' => ['{{ owner }}', true, null],
                'blocks' => [$this->block('n', 'paragraph', ['text' => 'by {{ owner }}'], ['if' => 'owner'])],
            ], ['each' => 'decisions']),
            $this->block('e', 'delimiter', [], ['unless' => 'decisions']),
        ], '2.31.7');

        return Template::of('minutes', 'Minutes', Purpose::Content, $body, [
            Field::text('place', 'Place'),
            Field::rows('decisions', 'Decisions', [Field::text('decision', 'Decision'), Field::text('owner', 'Owner')]),
        ], format: Format::Ujo);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, string>   $directive
     * @param array<string, mixed>    $tunes
     *
     * @return array<string, mixed>
     */
    private function block(string $id, string $type, array $data, array $directive = [], array $tunes = []): array
    {
        if ([] !== $directive) {
            $tunes = ['template' => $directive, ...$tunes];
        }

        return ['id' => $id, 'type' => $type, 'data' => (object) $data, ...([] === $tunes ? [] : ['tunes' => $tunes])];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     */
    private function ujo(array $blocks, ?string $version = null): string
    {
        return json_encode(['time' => 1_765_000_000_000, 'blocks' => $blocks, ...(null === $version ? [] : ['version' => $version])], \JSON_THROW_ON_ERROR);
    }
}
