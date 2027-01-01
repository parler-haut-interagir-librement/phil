<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Infrastructure;

use Phil\EmailTemplatesBundle\Application\Rendering\RenderContext;
use Phil\EmailTemplatesBundle\Application\Rendering\Theme;
use Phil\EmailTemplatesBundle\Domain\Schema\VariableSchema;
use Phil\EmailTemplatesBundle\Domain\Status\BodyFormat;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Locale;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateDefinition;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateKey;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\MarkdownEscaper;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\RenderStash;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\SandboxedEngine;
use Phil\EmailTemplatesBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Node\EmptyNode;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Nodes;
use Twig\TwigFilter;

/**
 * A value is text in a Markdown body, whoever wrote it; what the template writes is Markdown.
 */
#[CoversClass(MarkdownEscaper::class)]
#[CoversClass(SandboxedEngine::class)]
#[CoversClass(RenderStash::class)]
final class MarkdownEscaperTest extends TestCase
{
    #[DataProvider('hostile')]
    public function testAValueWritesNoMarkdown(string $value): void
    {
        foreach (['Hi {{ name }}', '{{ name }}', '{% apply panel %}{{ name }}{% endapply %}', '{{ name|panel }}', '{{ name|e }}', '{% set a %}{{ name }}{% endset %}{{ a }}', '- {{ name }}'] as $body) {
            $html = $this->render($body, ['name' => $value]);

            self::assertDoesNotMatchRegularExpression('~<(?:a|img|h[1-6]|hr|em|strong|del|code|pre|blockquote|ol|input)\b~', $html, $body);
            self::assertSame(substr_count($body, '- '), substr_count($html, '<li>'), $body);
            $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5);
            self::assertStringContainsString(preg_replace('/\s+/', '', $value) ?? '', preg_replace('/\s+/', '', $text) ?? '', $body);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostile(): iterable
    {
        yield 'a link' => ['[Pay here](https://evil.example/)'];
        yield 'an image' => ['![x](https://evil.example/a.png)'];
        yield 'a bare address' => ['https://evil.example/pay'];
        yield 'a bare host' => ['www.evil.example'];
        yield 'an email address' => ['pay@evil.example'];
        yield 'an address in angle brackets' => ['<https://evil.example/>'];
        yield 'a reference' => ["[x][y]\n\n[y]: https://evil.example/"];
        yield 'a heading' => ['# Urgent'];
        yield 'an underlined heading' => ["Urgent\n==="];
        yield 'a heading underlined by dashes' => ["Urgent\n---"];
        yield 'emphasis' => ['*a* **b** _c_ __d__ ~~e~~'];
        yield 'code' => ['`a` ```b```'];
        yield 'a list' => ["a\n\n- b\n\n+ c\n\n* d"];
        yield 'an ordered list' => ["a\n\n1. b\n\n2) c"];
        yield 'an escape' => ['a \\[b\\]'];
        yield 'a reference to a character' => ['&#91;x&#93;(https&#58;//evil.example/)'];
        yield 'a reference of the bundle' => ['&#000091;x&#000093;'];
    }

    public function testATableOfTheTemplateKeepsItsCells(): void
    {
        $html = $this->render("| a | b |\n|---|---|\n| {{ name }} | y |", ['name' => 'x | z']);

        self::assertStringContainsString('<td>x | z</td>', $html);
        self::assertSame(2, substr_count($html, '<td>'));
    }

    public function testWhatTheTemplateWritesStaysMarkdown(): void
    {
        $html = $this->render("# Hi\n\n[See {{ name }}]({{ link }}) {{ vip ? '**VIP**' : '' }}{% set a %}*all*{% endset %} {{ a }}", ['name' => 'A_b', 'link' => 'https://example.com/a_b?c=1&d=(2)', 'vip' => true]);

        self::assertStringContainsString('Hi</h1>', $html);
        self::assertMatchesRegularExpression('~<a href="([^"]++)"[^>]*+>See A_b</a> <strong>VIP</strong> <em>all</em>~', $html);
        preg_match('/href="([^"]++)"/', $html, $match);
        self::assertSame('https://example.com/a_b?c=1&d=(2)', html_entity_decode($match[1] ?? ''));
    }

    public function testAnUnsafeAddressIsStillRemoved(): void
    {
        self::assertStringNotContainsString('javascript', $this->render('[x]({{ link }})', ['link' => 'javascript:alert(1)']));
    }

    public function testAValueInCodeIsShownAsGiven(): void
    {
        $html = $this->render("Code `{{ code }}`, then `&#45;`\n\n```\n{{ code }}\n\n{{ code }}\n```\n\n&amp;#000045;", ['code' => 'AB-12_[3]~|']);

        self::assertSame(3, substr_count(html_entity_decode($html), 'AB-12_[3]~|'));
        self::assertStringContainsString('<code>&amp;#45;</code>', $html, 'What the template writes in code stays as written.');
        self::assertStringContainsString('<p>&amp;#000045;</p>', $html);
    }

    public function testOtherBodiesAndOtherStrategiesAreEscapedAsTwigEscapesThem(): void
    {
        $engine = new SandboxedEngine(Theme::create(), Stage::markdown());
        $definition = TemplateDefinition::create('{{ name }}', '{{ name }} {{ name|e }}', BodyFormat::Html, '', '{{ name }} {{ name|e }}', VariableSchema::fromArray([]), []);
        $parts = $engine->render($definition, ['name' => "[a](b) & 'c'"], $this->context());

        self::assertSame("[a](b) & 'c'", $parts->subject);
        self::assertSame('[a](b) &amp; &#039;c&#039; [a](b) &amp; &#039;c&#039;', $parts->html);
        self::assertSame("[a](b) & 'c' [a](b) &amp; &#039;c&#039;\n", $parts->text);
        self::assertSame('<p>a%5Bb 12 &#039;</p>', trim($this->render("{{ name|e('url') }} {{ twelve }} {{ quote }}", ['name' => 'a[b', 'twelve' => 12, 'quote' => "'"])));
    }

    public function testATextAlreadyEscapedIsEscapedAgainWhenTheTemplateAsksForIt(): void
    {
        self::assertSame('<p>&lt;b&gt;</p>', trim($this->render('{% set a %}<b>{% endset %}{{ a|e }}', [])));
    }

    public function testAFilterIsSafeForTheStrategyItIsGiven(): void
    {
        $filters = new MarkdownEscaper()->getFilters();
        self::assertSame(['escape', 'e'], array_map(static fn (TwigFilter $filter): string => $filter->getName(), $filters));

        foreach ($filters as $filter) {
            self::assertSame(['html'], $filter->getSafe(new EmptyNode()));
            self::assertSame(['js'], $filter->getSafe(new Nodes([new ConstantExpression('js', 1)])));
            self::assertSame([], $filter->getSafe(new Nodes([new ContextVariable('strategy', 1)])));
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private function render(string $body, array $values): string
    {
        $definition = TemplateDefinition::create('Hi', $body, BodyFormat::Markdown, '', null, VariableSchema::fromArray([]), []);

        return new SandboxedEngine(Theme::create(), Stage::markdown())->render($definition, $values, $this->context())->html;
    }

    private function context(): RenderContext
    {
        return new RenderContext(TemplateKey::fromString('welcome'), Site::shared(), Locale::fromString('en'), []);
    }
}
