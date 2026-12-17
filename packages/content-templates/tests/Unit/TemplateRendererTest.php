<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use DateTimeZone;
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Names;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\RenderedContent;
use Phil\ContentTemplates\Scene;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplates\Values;
use Phil\ContentTemplates\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TemplateRenderer::class)]
#[CoversClass(Scene::class)]
#[CoversClass(RenderedContent::class)]
#[CoversClass(Names::class)]
#[CoversClass(Values::class)]
#[CoversClass(InvalidFill::class)]
#[CoversClass(MissingFields::class)]
final class TemplateRendererTest extends TestCase
{
    private const string NOTICE = <<<'BODY'
        # Meeting of {{ today }}

        - Time: {{ time }}
        {{#if place}}
        - Place: {{ place }}
        {{/if}}
        - Agenda: {{ agenda }}

        {{#if decisions}}
        | Decision | Owner | Due |
        |---|---|---|
        {{#each decisions}}
        | {{ decision }} | {{ owner }} | {{ due }} |
        {{/each}}
        {{/if}}
        Next meeting: {{ next }}
        BODY;

    private TemplateRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new TemplateRenderer(new MockClock('2026-12-04 23:30:00', 'UTC'));
    }

    public function testAnOptionalParagraphLeavesNoEmptyBullet(): void
    {
        $template = $this->notice();

        self::assertSame(<<<'TEXT'
            # Meeting of 2026-12-04

            - Time: 19:00
            - Place: Lévis, 12 rue Wolfe
            - Agenda: Budget

            Next meeting: 2027-01-08
            TEXT, $this->renderer->render($template, ['time' => '19:00', 'place' => 'Lévis, 12 rue Wolfe', 'agenda' => 'Budget', 'next' => '2027-01-08'])->text);

        self::assertSame(<<<'TEXT'
            # Meeting of 2026-12-04

            - Time: 19:00
            - Agenda: Budget

            Next meeting: 2027-01-08
            TEXT, $this->renderer->render($template, ['time' => '19:00', 'place' => '  ', 'agenda' => 'Budget', 'next' => '2027-01-08'])->text);
    }

    public function testRowsAreRepeatedUnderOneHeader(): void
    {
        $content = $this->renderer->render($this->notice(), [
            'time' => '19:00',
            'agenda' => 'Budget',
            'decisions' => [
                ['decision' => 'Adopt the budget', 'owner' => 'Ana', 'due' => '2026-12-15'],
                ['decision' => 'Book the hall', 'owner' => 'Bo'],
            ],
            'next' => '2027-01-08',
        ]);

        self::assertSame(<<<'TEXT'
            # Meeting of 2026-12-04

            - Time: 19:00
            - Agenda: Budget

            | Decision | Owner | Due |
            |---|---|---|
            | Adopt the budget | Ana | 2026-12-15 |
            | Book the hall | Bo |  |
            Next meeting: 2027-01-08
            TEXT, $content->text);
        self::assertSame('minutes', $content->templateId);
        self::assertSame('', $content->locale);
        self::assertSame(Format::Markdown, $content->format);
    }

    public function testThePreviewWritesLabelsAndPaths(): void
    {
        $template = Template::of('p', 'P', Purpose::Content, ['en' => '{{ title }} {{ today }} {{ now }} {{ author.name }} {{ parent.title }}{{#each rows}} {{ c }}/{{ d }}{{/each}}', 'fr' => 'fr'], [
            Field::text('title', 'Title *'),
            Field::rows('rows', 'Rows', [Field::text('c', 'Column C'), Field::text('d', 'D', required: true)], required: true),
        ]);

        $preview = $this->renderer->preview($template, Context::of(['author.name' => 'Ana'], new DateTimeZone('America/Toronto')), 'en_CA');

        self::assertSame('\\[Title \\*\\] 2026-12-04 2026-12-04 18:30 Ana \\[parent.title\\] \\[Column C\\]/\\[D\\]', $preview->text);
        self::assertSame(['p', 'en', Format::Markdown], [$preview->templateId, $preview->locale, $preview->format]);
        self::assertSame('[Title *] 2026-12-04 2026-12-04 23:30 [author.name] [parent.title] [Column C]/[D]', $this->renderer->preview(Template::of('t', 'T', Purpose::Content, $template->body('en'), $template->fields(), format: Format::Text))->text);
    }

    public function testValuesAreEscapedAndTheBodyIsNot(): void
    {
        $template = Template::of('a', 'A', Purpose::SupportReply, '**Hello** {{ name }}, see <{{ link }}>.', [Field::text('name', 'Name'), Field::text('link', 'Link')]);

        self::assertSame('**Hello** \[Ana\](https\://evil.example), see <x\>>.', $this->renderer->render($template, ['name' => '[Ana](https://evil.example)', 'link' => 'x>'])->text);

        $html = Template::of('b', 'B', Purpose::SupportReply, '<p>{{ name }}</p>', [Field::text('name', 'Name')], format: Format::Html);
        self::assertSame('<p>&lt;b&gt;Ana&lt;/b&gt;</p>', $this->renderer->render($html, ['name' => '<b>Ana</b>'])->text);
    }

    public function testVariables(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{ today }}|{{ now }}|{{ author.name }}|{{ parent.title }}|{{ ticket.subject }}', variables: Variables::standard()->with('ticket.subject', 'Subject'));
        $context = Context::of(['author.name' => 'Ana *B*', 'ticket.subject' => 'Refund', 'unused' => 'ignored'], new DateTimeZone('America/Toronto'));

        self::assertSame('2026-12-04|2026-12-04 18:30|Ana \*B\*||Refund', $this->renderer->render($template, [], $context)->text);
        self::assertSame('2026-12-04|2026-12-04 23:30|||', $this->renderer->render($template)->text);
        self::assertSame('2026-12-05|2026-12-05 08:30|||', $this->renderer->render($template, [], Context::of([], new DateTimeZone('Asia/Tokyo')))->text);
    }

    public function testTheClockAlwaysWritesTodayAndNow(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{ today }} {{ now }}');

        self::assertSame('2026-12-04 2026-12-04 23:30', $this->renderer->render($template, [], Context::of(['today' => 'yesterday', 'now' => 'never']))->text);
    }

    public function testABlankColumnNeverShowsTheFieldOrVariableAroundIt(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#each people}}[{{ city }}|{{ name }}]{{/each}} {{ city }}', [
            Field::text('city', 'City'),
            Field::rows('people', 'People', [Field::text('city', 'City'), Field::text('name', 'Name')]),
        ]);

        self::assertSame('[|Ana][Lévis|] Québec', $this->renderer->render($template, ['city' => 'Québec', 'people' => [['name' => 'Ana'], ['city' => 'Lévis']]])->text);
    }

    public function testNestedRows(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, "{{#each topics}}\n# {{ title }}\n{{#each actions}}\n- {{ title }} ({{ who }})\n{{/each}}\n{{/each}}", [
            Field::rows('topics', 'Topics', [Field::text('title', 'Title')]),
            Field::rows('actions', 'Actions', [Field::text('title', 'Title'), Field::text('who', 'Who')]),
        ]);

        self::assertSame("# A\n- x (Ana)\n- y ()\n# B\n- x (Ana)\n- y ()\n", $this->renderer->render($template, [
            'topics' => [['title' => 'A'], ['title' => 'B']],
            'actions' => [['title' => 'x', 'who' => 'Ana'], ['title' => 'y']],
        ])->text);
    }

    public function testElseBranches(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#if a}}A{{else}}not A{{/if}} {{#unless a}}no A{{else}}A{{/unless}} {{#each r}}{{ c }}{{else}}no rows{{/each}} {{#if r}}rows{{else}}none{{/if}}', [
            Field::text('a', 'A'),
            Field::rows('r', 'R', [Field::text('c', 'C')]),
        ]);

        self::assertSame('not A no A no rows none', $this->renderer->render($template)->text);
        self::assertSame('A A 12 rows', $this->renderer->render($template, ['a' => 'x', 'r' => [['c' => '1'], ['c' => '2']]])->text);
        self::assertSame('A A  rows', $this->renderer->render($template, ['a' => '0', 'r' => [[]]])->text);
    }

    public function testConditionsOnVariablesAndColumns(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#if author.name}}by {{ author.name }}{{else}}anonymous{{/if}}{{#each r}}{{#unless c}}-{{/unless}}{{/each}}', [
            Field::rows('r', 'R', [Field::text('c', 'C')]),
        ]);

        self::assertSame('anonymous-', $this->renderer->render($template, ['r' => [['c' => ' ']]])->text);
        self::assertSame('by Ana', $this->renderer->render($template, ['r' => [['c' => 'x']]], Context::of(['author.name' => 'Ana']))->text);
    }

    public function testTheBodyOfTheLocale(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, ['en' => 'Hello {{ name }}', 'fr' => 'Bonjour {{ name }}'], [Field::text('name', 'Name')]);

        $content = $this->renderer->render($template, ['name' => 'Ana'], null, 'fr_CA');
        self::assertSame('Bonjour Ana', $content->text);
        self::assertSame('fr', $content->locale);
        self::assertSame('Hello Ana', $this->renderer->render($template, ['name' => 'Ana'])->text);
    }

    public function testValuesOfEveryKind(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{ a }} {{ b }} {{ c }} {{ d }}', [Field::text('a', 'A'), Field::text('b', 'B'), Field::text('c', 'C'), Field::text('d', 'D')], format: Format::Text);

        self::assertSame("3 1.5  x\ny", $this->renderer->render($template, ['a' => 3, 'b' => 1.5, 'c' => null, 'd' => "x\r\ny"])->text);
    }

    public function testRequiredFieldsAreAllNamed(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '', [
            Field::text('title', 'Title', required: true),
            Field::text('note', 'Note'),
            Field::rows('decisions', 'Decisions', [Field::text('what', 'What', required: true), Field::text('owner', 'Owner', required: true)], required: true),
            Field::rows('actions', 'Actions', [Field::text('what', 'What', required: true)]),
        ]);

        try {
            $this->renderer->render($template, ['title' => ' ', 'actions' => [['what' => 'x'], ['what' => '']]]);
            self::fail('The template was filled.');
        } catch (MissingFields $missingFields) {
            self::assertSame(['title', 'decisions', 'actions.2.what'], $missingFields->fields);
            self::assertSame('Required fields are blank: title, decisions, actions.2.what.', $missingFields->getMessage());
        }

        try {
            $this->renderer->render($template, ['title' => 'T', 'decisions' => [['what' => 'x', 'owner' => ' '], ['owner' => 'Bo']]]);
            self::fail('The template was filled.');
        } catch (MissingFields $missingFields) {
            self::assertSame(['decisions.1.owner', 'decisions.2.what'], $missingFields->fields);
        }

        self::assertSame('', $this->renderer->render($template, ['title' => 'T', 'decisions' => [['what' => 'x', 'owner' => 'Ana']]])->text);
    }

    public function testFiveHundredRows(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#each r}}{{ c }}{{/each}}', [Field::rows('r', 'R', [Field::text('c', 'C')])]);

        self::assertSame(str_repeat('x', 500), $this->renderer->render($template, ['r' => array_fill(0, 500, ['c' => 'x'])])->text);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'unknown field' => [['title' => 'x'], 'The template has no field "title".'];
        yield 'text not a text' => [['note' => ['x']], 'The field "note" is not a text.'];
        yield 'text with a control character' => [['note' => "a\x00"], 'The field "note" is not UTF-8, is longer than 10 000 characters or holds a control character.'];
        yield 'rows not a list' => [['r' => 'x'], 'The rows "r" are not a list of at most 500 rows.'];
        yield 'rows keyed' => [['r' => ['a' => ['c' => 'x']]], 'The rows "r" are not a list of at most 500 rows.'];
        yield 'five hundred and one rows' => [['r' => array_fill(0, 501, ['c' => 'x'])], 'The rows "r" are not a list of at most 500 rows.'];
        yield 'row not an array' => [['r' => [['c' => 'x'], 'y']], 'The row 2 of "r" is not an array of columns.'];
        yield 'unknown column' => [['r' => [['c' => 'x', 'd' => 'y']]], 'The rows "r" have no column "d".'];
        yield 'column not a text' => [['r' => [['c' => 'x'], ['c' => ['y']]]], 'The column "c" of the row 2 of "r" is not a text.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusedValues')]
    public function testRefusedValuesThrow(array $values, string $message): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '', [Field::text('note', 'Note'), Field::rows('r', 'R', [Field::text('c', 'C')])]);

        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->renderer->render($template, $values);
    }

    public function testTheTextStopsAtOneMebibyte(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#each r}}{{ c }}{{/each}}', [Field::rows('r', 'R', [Field::text('c', 'C')])], format: Format::Text);
        $exactly = array_fill(0, 104, ['c' => str_repeat('x', 10_000)]);
        $exactly[] = ['c' => str_repeat('x', 8_576)];

        self::assertSame(1_048_576, \strlen($this->renderer->render($template, ['r' => $exactly])->text));

        $exactly[] = ['c' => 'x'];
        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The filled text would be longer than 1 MiB.');

        $this->renderer->render($template, ['r' => $exactly]);
    }

    public function testTheBodyTextCountsTowardsTheBound(): void
    {
        $template = Template::of('a', 'A', Purpose::Content, '{{#each r}}'.str_repeat('y', 60_000).'{{/each}}', [Field::rows('r', 'R', [Field::text('c', 'C')])]);

        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The filled text would be longer than 1 MiB.');

        $this->renderer->render($template, ['r' => array_fill(0, 18, [])]);
    }

    private function notice(): Template
    {
        return Template::of('minutes', 'Minutes', Purpose::Content, self::NOTICE, [
            Field::text('time', 'Time', required: true),
            Field::text('place', 'Place', 'Leave blank for a remote meeting'),
            Field::text('agenda', 'Agenda'),
            Field::rows('decisions', 'Decisions', [Field::text('decision', 'Decision'), Field::text('owner', 'Owner'), Field::text('due', 'Due')]),
            Field::text('next', 'Next meeting'),
        ]);
    }
}
