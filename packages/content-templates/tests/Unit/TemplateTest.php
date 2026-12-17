<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Names;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Syntax\Text;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Template::class)]
#[CoversClass(Names::class)]
#[CoversClass(InvalidTemplate::class)]
#[CoversClass(InvalidSyntax::class)]
final class TemplateTest extends TestCase
{
    public function testADeclaration(): void
    {
        $summary = Field::text('summary', 'Summary');
        $template = Template::of(
            id: 'meeting.minutes-1_a',
            label: '  Minutes  ',
            purpose: Purpose::Content,
            body: '{{ summary }}',
            fields: [$summary],
            scope: Scope::container('book', '7'),
            format: Format::Html,
            description: '  For each meeting.  ',
            guides: ['  Who came?  ', 'What was decided?'],
            variables: Variables::none(),
        );

        self::assertSame('meeting.minutes-1_a', $template->id);
        self::assertSame('Minutes', $template->label);
        self::assertSame(Purpose::Content, $template->purpose);
        self::assertSame('book:7', $template->scope->key());
        self::assertSame(Format::Html, $template->format);
        self::assertSame('For each meeting.', $template->description);
        self::assertSame(['Who came?', 'What was decided?'], $template->guides);
        self::assertSame([], $template->variables->all());
        self::assertSame([$summary], $template->fields());
        self::assertSame($summary, $template->field('summary'));
        self::assertNull($template->field('other'));
        self::assertSame(['' => '{{ summary }}'], array_combine($template->locales(), [$template->body()]));
    }

    public function testTheDefaults(): void
    {
        $template = Template::of('a', 'A', Purpose::SupportReply, 'Hello {{ author.name }}');

        self::assertTrue($template->scope->isGlobal());
        self::assertSame(Format::Markdown, $template->format);
        self::assertSame('', $template->description);
        self::assertSame([], $template->guides);
        self::assertSame([], $template->fields());
        self::assertEquals(Variables::standard(), $template->variables);
    }

    public function testBodiesByLocale(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, ['en' => 'Hello', 'fr-CA' => 'Allô', 'FR' => 'Bonjour', 'pt_br' => 'Olá']);

        self::assertSame(['en', 'fr_ca', 'fr', 'pt_br'], $template->locales());
        self::assertSame('Hello', $template->body());
        self::assertSame('Hello', $template->body('de'));
        self::assertSame('Allô', $template->body('fr_CA'));
        self::assertSame('Allô', $template->body('fr-ca'));
        self::assertSame('Bonjour', $template->body('fr'));
        self::assertSame('Bonjour', $template->body('fr_BE'));
        self::assertSame('Olá', $template->body('pt-BR'));
        self::assertSame('Hello', $template->body('pt'));
        self::assertSame('en', $template->localeFor(null));
        self::assertSame('fr_ca', $template->localeFor('FR_ca'));
    }

    public function testTheBodyOfEveryLocaleComesBeforeTheFirst(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, ['en' => 'Hello', 'und' => 'x']);
        self::assertSame('Hello', $template->body('de'));

        $any = Template::of('a', 'A', Purpose::Content, 'Any');
        self::assertSame('', $any->localeFor('fr'));
        self::assertSame('Any', $any->body('fr'));
    }

    public function testThirtyTwoLocales(): void
    {
        $bodies = [];

        foreach (range(0, 31) as $i) {
            $bodies['en_'.str_pad((string) $i, 2, '0', \STR_PAD_LEFT)] = 'x';
        }

        self::assertCount(32, Template::of('a', 'A', Purpose::Content, $bodies)->locales());
    }

    public function testTheNodesOfALocale(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, ['en' => 'Hello', 'fr' => 'Allô']);

        self::assertEquals([new Text('Allô')], $template->nodes('fr'));
        self::assertSame([], $template->nodes('de'));
    }

    public function testTheBounds(): void
    {
        self::assertSame(str_repeat('a', 128), Template::of(str_repeat('a', 128), 'A', Purpose::Content, '')->id);
        self::assertSame(str_repeat('é', 200), Template::of('a', str_repeat('é', 200), Purpose::Content, '')->label);
        self::assertSame(str_repeat('é', 1_000), Template::of('a', 'A', Purpose::Content, '', description: str_repeat('é', 1_000))->description);
        self::assertCount(20, Template::of('a', 'A', Purpose::Content, '', guides: array_fill(0, 20, str_repeat('é', 500)))->guides);
        self::assertCount(64, Template::of('a', 'A', Purpose::Content, '', fields: array_map(static fn (int $i): Field => Field::text('f'.$i, 'F'), range(1, 64)))->fields());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'empty identifier' => [['id' => ''], 'The identifier is not 1 to 128 lower-case letters, digits, "-", "_" or ".".'];
        yield 'long identifier' => [['id' => str_repeat('a', 129)], 'The identifier is not 1 to 128'];
        yield 'upper-case identifier' => [['id' => 'A'], 'The identifier is not'];
        yield 'identifier with a dot first' => [['id' => '.a'], 'The identifier is not'];
        yield 'identifier with a new line' => [['id' => "a\n"], 'The identifier is not'];
        yield 'blank label' => [['label' => '  '], 'The label is not 1 to 200 characters.'];
        yield 'long label' => [['label' => str_repeat('é', 201)], 'The label is not 1 to 200 characters.'];
        yield 'label not UTF-8' => [['label' => "\xFF"], 'The label is not UTF-8.'];
        yield 'long description' => [['description' => str_repeat('é', 1_001)], 'The description is not 0 to 1000 characters.'];
        yield 'twenty-one guides' => [['guides' => array_fill(0, 21, 'Why?')], 'A template has at most 20 guiding questions.'];
        yield 'blank guide' => [['guides' => [' ']], 'A guiding question is not 1 to 500 characters.'];
        yield 'long guide' => [['guides' => [str_repeat('é', 501)]], 'A guiding question is not 1 to 500 characters.'];
        yield 'sixty-five fields' => [['fields' => array_map(static fn (int $i): Field => Field::text('f'.$i, 'F'), range(1, 65))], 'A template has at most 64 fields.'];
        yield 'field twice' => [['fields' => [Field::text('a', 'A'), Field::text('b', 'B'), Field::text('a', 'A')]], 'The field "a" is declared twice.'];
        yield 'field named as a variable' => [['fields' => [Field::text('today', 'Today')]], 'The field "today" has the name of a variable.'];
        yield 'field named as the start of a variable' => [['fields' => [Field::text('author', 'Author')]], 'The field "author" has the name of a variable.'];
        yield 'no body' => [['body' => []], 'A template has 1 to 32 bodies.'];
        yield 'thirty-three bodies' => [['body' => array_combine(array_map(static fn (int $i): string => 'en_'.str_pad((string) $i, 2, '0', \STR_PAD_LEFT), range(0, 32)), array_fill(0, 33, 'x'))], 'A template has 1 to 32 bodies.'];
        yield 'not a locale' => [['body' => ['english' => 'x']], '"english" is not a locale.'];
        yield 'locale a number' => [['body' => ['0' => 'x']], '"0" is not a locale.'];
        yield 'locale with a space' => [['body' => ['en US' => 'x']], '"en US" is not a locale.'];
        yield 'locale with a new line' => [['body' => ["en\n" => 'x']], 'is not a locale.'];
        yield 'locale twice' => [['body' => ['fr_CA' => 'x', 'fr-ca' => 'y']], 'The locale "fr-ca" has two bodies.'];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refused')]
    public function testARefusedDeclarationThrows(array $arguments, string $message): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains($message);

        Template::of(...[...['id' => 'a', 'label' => 'A', 'purpose' => Purpose::Content, 'body' => ''], ...$arguments]); // @phpstan-ignore argument.type
    }

    public function testAFieldMayBeNamedLikeTheEndOfAVariable(): void
    {
        self::assertNotNull(Template::of('a', 'A', Purpose::Content, '{{ name }}', [Field::text('name', 'Name')])->field('name'));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'unknown value' => ["a\n{{ title }}", 2, '"title" is neither a field nor a variable of the template'];
        yield 'undeclared path of a variable' => ['{{ author.email }}', 1, '"author.email" is neither'];
        yield 'start of a variable' => ['{{ author }}', 1, '"author" is neither'];
        yield 'column outside its rows' => ['{{ owner }}', 1, '"owner" is neither'];
        yield 'dotted field' => ['{{ place.city }}', 1, '"place.city" is neither'];
        yield 'rows as a value' => ["\n\n{{ decisions }}", 3, 'the rows "decisions" are written by "{{#each decisions}}", not as a value'];
        yield 'unknown block' => ["{{#if title}}\n{{/if}}", 1, '"title" is neither a field nor a variable of the template'];
        yield 'each over a text' => ['{{#each place}}{{/each}}', 1, '"{{#each place}}" repeats only rows'];
        yield 'each over a variable' => ['{{#each today}}{{/each}}', 1, '"{{#each today}}" repeats only rows'];
        yield 'each over a column' => ['{{#each decisions}}{{#each owner}}{{/each}}{{/each}}', 1, '"{{#each owner}}" repeats only rows'];
        yield 'each over an unknown name' => ['{{#each nothing}}{{/each}}', 1, '"nothing" is neither'];
        yield 'each inside itself' => ["{{#each decisions}}\n{{#each decisions}}{{/each}}{{/each}}", 2, '"{{#each decisions}}" stands inside itself'];
        yield 'unknown inside a block' => ["{{#if place}}\n{{ x }}{{/if}}", 2, '"x" is neither'];
        yield 'unknown in an else' => ["{{#if place}}{{else}}\n{{ x }}{{/if}}", 2, '"x" is neither'];
        yield 'column in the else of its each' => ['{{#each decisions}}{{else}}{{ owner }}{{/each}}', 1, '"owner" is neither'];
        yield 'unknown in each' => ['{{#each decisions}}{{ x }}{{/each}}', 1, '"x" is neither'];
        yield 'rows as a value inside a block' => ['{{#if place}}{{ decisions }}{{/if}}', 1, 'the rows "decisions" are written by'];
    }

    #[DataProvider('refusedNames')]
    public function testABodyNamingWhatIsNotDeclaredThrows(string $body, int $line, string $message): void
    {
        try {
            Template::of('a', 'A', Purpose::Content, ['en' => 'fine', 'fr' => $body], [
                Field::text('place', 'Place'),
                Field::rows('decisions', 'Decisions', [Field::text('owner', 'Owner')]),
            ]);
            self::fail('The template was built.');
        } catch (InvalidSyntax $invalidSyntax) {
            self::assertSame($line, $invalidSyntax->bodyLine);
            self::assertStringContainsString(\sprintf('Line %d: %s', $line, $message), $invalidSyntax->getMessage());
        }
    }

    public function testWhatABodyMayName(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, <<<'BODY'
            {{ place }} {{ today }} {{ now }} {{ author.name }} {{ parent.title }}
            {{#if decisions}}{{#unless place}}x{{/unless}}{{/if}}
            {{#each decisions}}{{ owner }} {{ place }}{{#if owner}}{{ owner }}{{/if}}{{/each}}
            {{#each decisions}}{{#each actions}}{{ owner }} {{ what }}{{/each}}{{/each}}
            BODY, [
            Field::text('place', 'Place'),
            Field::rows('decisions', 'Decisions', [Field::text('owner', 'Owner')]),
            Field::rows('actions', 'Actions', [Field::text('what', 'What')]),
        ]);

        self::assertCount(3, $template->fields());
    }

    public function testTheMeaningOfANameComesFromTheInnermostRows(): void
    {
        $outerName = Field::text('name', 'N');
        $innerName = Field::text('name', 'N');
        $text = Field::text('name', 'N');
        $outer = Field::rows('outer', 'O', [$outerName]);
        $inner = Field::rows('inner', 'I', [Field::text('other', 'X'), $innerName]);
        $names = new Names(['name' => $text, 'outer' => $outer, 'inner' => $inner], Variables::standard());

        self::assertSame([Names::COLUMN, $innerName, 1], $names->resolve('name', [$outer, $inner]));
        self::assertSame([Names::COLUMN, $outerName, 1], $names->resolve('name', [$inner, $outer]));
        self::assertSame([Names::COLUMN, $outerName, 0], $names->resolve('name', [$outer]));
        self::assertSame([Names::TEXT, $text, -1], $names->resolve('name', []));
        self::assertSame([Names::ROWS, $outer, -1], $names->resolve('outer', [$inner]));
        self::assertSame([Names::VARIABLE, null, -1], $names->resolve('author.name', [$outer]));
        self::assertSame([Names::VARIABLE, null, -1], $names->resolve('author', []));
        self::assertTrue($names->knows('author.name'));
        self::assertFalse($names->knows('author'));
        self::assertFalse($names->knows('name'));
    }

    public function testTheRowsOfAnEach(): void
    {
        $rows = Field::rows('r', 'R', [Field::text('c', 'C')]);

        self::assertSame($rows, Template::of('a', 'A', Purpose::Content, '', [$rows])->rowsField('r'));
    }
}
