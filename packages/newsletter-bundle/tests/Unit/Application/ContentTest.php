<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Content\ContentRenderer;
use Phil\NewsletterBundle\Application\Content\LinkRewriter;
use Phil\NewsletterBundle\Application\Content\RangeRefusal;
use Phil\NewsletterBundle\Application\Content\RenderedMessage;
use Phil\NewsletterBundle\Application\Content\SandboxedTemplates;
use Phil\NewsletterBundle\Application\Content\TextPart;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\SenderIdentity;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Mime\HtmlToTextConverter\HtmlToTextConverterInterface;
use Twig\Markup;

#[CoversClass(SandboxedTemplates::class)]
#[CoversClass(RangeRefusal::class)]
#[CoversClass(LinkRewriter::class)]
#[CoversClass(ContentRenderer::class)]
#[CoversClass(RenderedMessage::class)]
#[CoversClass(TextPart::class)]
final class ContentTest extends TestCase
{
    public function testASandboxedTemplateRendersWithTheFiltersAndTagsAllowed(): void
    {
        $sandbox = new SandboxedTemplates();
        $source = '{% set greeting = "hello" %}{% if items|length > 1 %}{% for item in items %}{{ item|upper }}{% if not loop.last %}, {% endif %}{% endfor %}{% endif %} {{ greeting|capitalize }} {{ html }} {{ markup }} {% apply lower %}OK{% endapply %}{% with {x: 1} %}{{ x }}{% endwith %}';

        self::assertSame('A, B Hello &lt;b&gt; <i>safe</i> ok1', $sandbox->render($source, ['items' => ['a', 'b'], 'html' => '<b>', 'markup' => new Markup('<i>safe</i>', 'UTF-8')]));
        self::assertSame('x', $sandbox->render('{{ value|default("x") }}', []));
        $sandbox->check('{{ value }}');
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('refused')]
    public function testASandboxedTemplateCannotReachTheApplication(string $source, array $context, string $message): void
    {
        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new SandboxedTemplates()->render($source, $context);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a function' => ['{{ include("x") }}', [], 'The template cannot be rendered: Function "include" is not allowed'];
        yield 'a method' => ['{{ date.format("Y") }}', ['date' => new DateTimeImmutable()], 'Calling "format" method'];
        yield 'a property' => ['{{ object.public }}', ['object' => new class {
            public string $public = 'x';
        }], 'Calling "public" property'];
        yield 'a tag' => ['{% macro m() %}{% endmacro %}', [], 'Tag "macro" is not allowed'];
        yield 'a filter' => ['{{ "x"|raw }}', [], 'Filter "raw" is not allowed'];
        yield 'the range operator' => ['{% for i in 1..1000000000 %}{% endfor %}', [], 'A template of the newsletter cannot use the range operator ".."'];
        yield 'a syntax error' => ['{{ x', [], 'The template cannot be rendered: Unexpected token'];
        // CVE-2026-156288, fixed in Twig 3.32.1: the result of an operator escaped the check of `__toString()`.
        yield 'an object joined after an operator' => ['{{ ([object] + [])|join }}', ['object' => new class {
            public function __toString(): string
            {
                return 'S3CRET-STRING';
            }
        }], 'Calling "__tostring" method'];
        yield 'an object printed' => ['{{ date }}', ['date' => new DateTimeImmutable()], 'The template cannot be rendered'];
    }

    /**
     * The advisories of Twig 3.31.1: `join` on an object that is not iterable, `__toString()` reached through an
     * assignment, a test, a spread argument or a captured block, none of which the policy allows.
     */
    #[DataProvider('leaks')]
    public function testASandboxedTemplateNeverRevealsAnObjectOfTheContext(string $source): void
    {
        $object = new class {
            public string $secret = 'S3CRET-PROPERTY';

            public function __toString(): string
            {
                return 'S3CRET-STRING';
            }
        };
        $plain = new class {
            public string $secret = 'S3CRET-PROPERTY';
        };

        try {
            $output = new SandboxedTemplates()->render($source, ['object' => $object, 'plain' => $plain]);
        } catch (InvalidNewsletterValue $invalidNewsletterValue) {
            self::assertStringStartsWith('The template cannot be rendered: ', $invalidNewsletterValue->getMessage());
            self::assertStringNotContainsString('S3CRET', $invalidNewsletterValue->getMessage());

            return;
        }

        self::assertStringNotContainsString('S3CRET', $output);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function leaks(): iterable
    {
        yield 'join on an object' => ['{{ plain|join(",") }}'];
        yield 'join on a stringable object' => ['{{ object|join(",") }}'];
        yield 'join on a list of objects' => ['{{ [object]|join }}'];
        yield 'first of an object' => ['{{ plain|first }}'];
        yield 'last of an object' => ['{{ plain|last }}'];
        yield 'a loop over an object' => ['{% for value in plain %}{{ value }}{% endfor %}'];
        yield 'an assignment' => ['{% set copy = object %}{{ copy }}'];
        yield 'an assignment expression' => ['{{ (copy = object) }}'];
        yield 'a captured block' => ['{% set copy %}{{ object }}{% endset %}{{ copy }}'];
        yield 'a test input' => ['{{ object is empty ? "e" : "f" }}'];
        yield 'a concatenation' => ['{{ object ~ "" }}'];
        yield 'a filter input' => ['{{ object|upper }}'];
        yield 'a spread argument' => ['{{ "%s"|format(...[object]) }}'];
    }

    public function testCheckRefusesWhatDoesNotCompile(): void
    {
        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('The template does not compile: A template of the newsletter cannot use the range operator ".."');

        new SandboxedTemplates()->check('{{ 1..2|join }}');
    }

    public function testTheOutputIsBounded(): void
    {
        $sandbox = new SandboxedTemplates();
        $big = str_repeat('x', 1_048_576);
        self::assertSame(1_048_576, \strlen($sandbox->render('{{ big }}', ['big' => $big])));

        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('A template writes at most 1048576 bytes.');
        $sandbox->render('{{ big }}{{ big }}', ['big' => $big]);
    }

    public function testCompiledTemplatesAreKeptThenForgotten(): void
    {
        $sandbox = new SandboxedTemplates();
        $compiled = new ReflectionProperty(SandboxedTemplates::class, 'compiled');

        $sandbox->render('a', []);
        $sandbox->render('a', []);
        self::assertCount(1, (array) $compiled->getValue($sandbox));

        for ($i = 0; $i < 63; ++$i) {
            $sandbox->render('t'.$i, []);
        }

        self::assertCount(64, (array) $compiled->getValue($sandbox));
        self::assertSame('next', $sandbox->render('next', []));
        self::assertCount(1, (array) $compiled->getValue($sandbox));

        $sandbox->reset();
        self::assertCount(0, (array) $compiled->getValue($sandbox));
        self::assertSame('again', $sandbox->render('again', []));
    }

    public function testLinksAreRewrittenForTracking(): void
    {
        $rewriter = new LinkRewriter();
        $track = static fn (string $url): string => 'https://t.example/?u='.rawurlencode($url);

        self::assertSame('<p>no link</p>', $rewriter->rewrite('<p>no link</p>', $track));
        self::assertSame(
            '<p><a href="https://t.example/?u=https%3A%2F%2Fexample.com%2Fa%3Fb%3D1">a</a> <a href="mailto:a@example.com">m</a> <a href="#top">t</a> <a href="javascript:alert(1)">j</a> <a href="https://t.example/?u=http%3A%2F%2Fexample.org%2F">o</a> <a>none</a></p>',
            $rewriter->rewrite('<p><a href=" https://example.com/a?b=1 ">a</a> <a href="mailto:a@example.com">m</a> <a href="#top">t</a> <a href="javascript:alert(1)">j</a> <a href="http://example.org">o</a> <a>none</a></p>', $track),
        );
    }

    public function testACampaignIsLaidOutByTheHouseLayout(): void
    {
        $renderer = new Newsletter()->renderer();
        $message = $renderer->campaign('Subject', 'Pre', "Hello **you** <script>alert(1)</script>\n\n[link](https://example.com)", null, ['list_name' => 'News', 'site' => 'default', 'unsubscribe_url' => 'https://u.example', 'preferences_url' => 'https://p.example']);

        self::assertSame('Subject', $message->subject);
        self::assertStringContainsString('<title>Subject</title>', $message->html);
        self::assertStringContainsString('>Pre</div>', $message->html);
        self::assertStringContainsString('<strong>you</strong>', $message->html);
        self::assertStringNotContainsString('<script>', $message->html);
        self::assertStringContainsString('href="https://example.com"', $message->html);
        self::assertStringContainsString('href="https://u.example"', $message->html);
        self::assertStringContainsString('href="https://p.example"', $message->html);
        self::assertStringContainsString('You receive this message as a subscriber of News.', $message->html);
        self::assertSame("Hello you\n\nlink <https://example.com>\n\nYou receive this message as a subscriber of News.\n\nYour preferences <https://p.example> · Unsubscribe <https://u.example>", $message->text);
    }

    public function testACampaignIsLaidOutByAStoredTemplateAndItsLinksTracked(): void
    {
        $renderer = new Newsletter()->renderer();
        $layout = new Template('house', null, '', '<h1>{{ subject }}</h1>{{ content }}<small>{{ preheader }}</small>', new DateTimeImmutable());

        $message = $renderer->campaign('S', 'P', '[a](https://example.com/a)', $layout, [], static fn (string $url): string => 'https://t.example/1');

        self::assertSame('<h1>S</h1><p><a href="https://t.example/1">a</a></p><small>P</small>', $message->html);
    }

    public function testTheHouseLayoutNamesTheSenderOnce(): void
    {
        $message = new Newsletter()->renderer()->campaign('S', '', 'Hello', null, ['unsubscribe_url' => '#', 'preferences_url' => '#'], sender: Newsletter::identity());

        self::assertTrue(Newsletter::identity()->isIn($message->text));
        self::assertSame(1, substr_count($message->html, 'Example Inc.'));
    }

    public function testAMessageWithoutSenderIsLeftAsItIs(): void
    {
        self::assertSame('<p>Hello</p>', new Newsletter()->renderer()->message('S', '<p>Hello</p>', null)->html);
    }

    public function testATemplateThatDoesNotNameTheSenderInFullGetsItAtTheEndOfItsBody(): void
    {
        $sender = new SenderIdentity('Fish & <Chips>', "1 Main Street\nL'Île", '514 555-0100');
        $renderer = new Newsletter()->renderer();
        $layout = static fn (string $source): Template => new Template('house', null, '', $source, new DateTimeImmutable());

        $message = $renderer->campaign('S', '', 'Hello </body>', $layout('<html><body>{{ content }}<i>{{ sender.name }}, {{ sender.contact }}</i></BODY></html>'), [], sender: $sender);
        self::assertStringEndsWith('</i><p style="margin: 16px; font-size: 13px; text-align: center;">Fish &amp; &lt;Chips&gt;<br>1 Main Street<br>'."\n".'L&#039;Île<br>514 555-0100</p></BODY></html>', $message->html);
        self::assertTrue($sender->isIn($message->text));

        $whole = $renderer->campaign('S', '', 'Hello', $layout('{{ content }}<i>{{ sender.name }}, {{ sender.mailing_address }}, {{ sender.contact }}</i>'), [], sender: $sender);
        self::assertStringEndsWith('</i>', $whole->html, 'A template that names the sender itself is left as it is.');
    }

    public function testATemplateOnItsOwnWritesTheSenderWhereItLikes(): void
    {
        $message = new Newsletter()->renderer()->template(new Template('t', null, 'From {{ sender.name }}', '<p>{{ sender.name }}, {{ sender.mailing_address }}, {{ sender.contact }}</p>', new DateTimeImmutable()), [], new SenderIdentity('Shop', '1 Main Street', '514 555-0100'));

        self::assertSame(['From Shop', '<p>Shop, 1 Main Street, 514 555-0100</p>'], [$message->subject, $message->html]);
    }

    public function testTheTextOfAnotherConverterIsTrimmed(): void
    {
        $converter = self::createStub(HtmlToTextConverterInterface::class);
        $converter->method('convert')->willReturn(" \nHello\n\n\nAda\n ");

        self::assertSame("Hello\n\nAda", new Newsletter()->renderer($converter)->text('<p>Hello</p>'));
    }

    public function testATemplateOnItsOwn(): void
    {
        $renderer = new Newsletter()->renderer();
        $message = $renderer->template(new Template('t', null, '  <b>Hi</b> {{ name }} &amp; co ', '<p>{{ subject }}</p>', new DateTimeImmutable()), ['name' => 'Ada'], Newsletter::identity());

        self::assertSame('Hi Ada & co', $message->subject);
        self::assertSame('<p>Hi Ada &amp; co</p><p style="margin: 16px; font-size: 13px; text-align: center;">Example Inc.<br>1 Main Street, Montréal QC H2X 1Y4<br>https://example.com/contact</p>', $message->html);
        self::assertStringStartsWith("Hi Ada & co\n", $message->text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textParts(): iterable
    {
        yield 'nothing' => [" \n ", ''];
        yield 'the head, styles, scripts and what is hidden' => ['<html><head><title>T</title><style>p {}</style></head><body><div style="color: red; display : none">pre</div><p hidden>h</p><script>x()</script><template>t</template><noscript>n</noscript><svg><text>s</text></svg>Body</body></html>', 'Body'];
        yield 'a style that only mentions display' => ['<div style="display: block">shown</div><span style="xdisplay:none">too</span>', "shown\n\ntoo"];
        yield 'a link and its address' => ['<p>Read <a href=" https://e.example/a?b=1&amp;c=2 ">this</a>.</p>', 'Read this <https://e.example/a?b=1&c=2>.'];
        yield 'a link whose words are its address' => ['<a href="http://e.example/y">http://e.example/y</a>', 'http://e.example/y'];
        yield 'an image as the words of a link' => ['<a href="https://e.example/i"><img src="x.png" alt=" Logo "></a>', 'Logo <https://e.example/i>'];
        yield 'a link without words' => ['<a href="HTTPS://e.example/i"><img src="x.png"></a>', 'HTTPS://e.example/i'];
        yield 'links that lead to no page' => ['<a href="#top">top</a> <a href="mailto:a@example.com">mail</a> <a href="javascript:x()">js</a> <a href="https://e.example/a b">space</a> <a>none</a>', 'top mail js space none'];
        yield 'blocks, line breaks and lists' => ['<h1>Hi &amp; you</h1><p>one<br>two</p><ul><li> a </li><li>b</li></ul><table><tr><td>c</td><th>d</th></tr><tr><td>e</td></tr></table><p>  end  </p>', "Hi & you\n\none\ntwo\n\n- a\n- b\n\nc d\n\ne\n\nend"];
        yield 'blank lines folded' => ['<p>a</p><div></div><p></p><p>b</p>', "a\n\nb"];
    }

    #[DataProvider('textParts')]
    public function testTheTextPartKeepsTheAddressOfEachLink(string $html, string $text): void
    {
        self::assertSame($text, new TextPart()->convert($html, 'UTF-8'));
    }
}
