<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit\Rendering;

use Phil\LandingPages\Exception\FormsUnavailable;
use Phil\LandingPages\Exception\UnsupportedSection;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\Rendering\FormEmbedder;
use Phil\LandingPages\Rendering\LandingPageRenderer;
use Phil\LandingPages\Rendering\RenderedPage;
use Phil\LandingPages\Section\Action;
use Phil\LandingPages\Section\Benefit;
use Phil\LandingPages\Section\Benefits;
use Phil\LandingPages\Section\CallToAction;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Form;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Image;
use Phil\LandingPages\Section\Proof;
use Phil\LandingPages\Section\Question;
use Phil\LandingPages\Section\Testimonial;
use Phil\LandingPages\Tests\Support\Custom;
use Phil\LandingPages\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LandingPageRenderer::class)]
#[CoversClass(RenderedPage::class)]
#[CoversClass(FormsUnavailable::class)]
#[CoversClass(UnsupportedSection::class)]
final class LandingPageRendererTest extends TestCase
{
    public function testAFullPage(): void
    {
        $rendered = new LandingPageRenderer($this->forms())->render(Pages::full());

        self::assertSame(
            '<article class="landing-page">'
            .'<section class="landing-hero"><h1>Play with us</h1><p class="landing-lead">Three days,<br>three hundred tables.</p><img src="/images/hall.jpg" alt="The main hall" width="1200" height="600"><p><a class="landing-action" href="#register">Register</a></p></section>'
            .'<section class="landing-proof"><h2>They came</h2><ul><li><figure><blockquote><p>The best weekend of the year.</p></blockquote><figcaption>Alex, <span class="landing-role">Organizer</span></figcaption></figure></li></ul></section>'
            .'<section class="landing-benefits"><h2>Why come</h2><ul><li><h3>Games</h3><p>Hundreds of them.</p></li></ul></section>'
            .'<section class="landing-call-to-action"><h2>Ready?</h2><p>Until March 1.</p><p><a class="landing-action" href="https://example.com/register">Register</a></p></section>'
            .'<section class="landing-faq"><h2>Questions</h2><details><summary>Is it free?</summary><p>Yes.</p></details></section>'
            .'<section class="landing-form"><h2>Register</h2><form data-form="festival-signup"></form></section>'
            .'</article>',
            $rendered->body,
        );
        self::assertSame('<title>Festival 2027</title><meta name="description" content="Three days of games in Québec."><meta name="robots" content="noindex">', $rendered->head);
        self::assertSame(['X-Robots-Tag' => 'noindex'], $rendered->headers);
    }

    public function testAPageWithoutItsOptionalParts(): void
    {
        $page = new LandingPage('launch', 'Launch', [
            new Faq([new Question('Free?', 'Yes.')]),
            new Hero('Later', image: new Image('/a.jpg', '')),
            new Proof([new Testimonial('Great.', 'Alex')]),
            new Benefits([new Benefit('Games')]),
            new CallToAction(new Action('Go', '/go')),
            new Form('signup'),
        ]);
        $rendered = new LandingPageRenderer($this->forms())->render($page);

        self::assertSame(
            '<article class="landing-page"><h1 class="landing-title">Launch</h1>'
            .'<section class="landing-faq"><details><summary>Free?</summary><p>Yes.</p></details></section>'
            .'<section class="landing-hero"><h2>Later</h2><img src="/a.jpg" alt="" loading="lazy"></section>'
            .'<section class="landing-proof"><ul><li><figure><blockquote><p>Great.</p></blockquote><figcaption>Alex</figcaption></figure></li></ul></section>'
            .'<section class="landing-benefits"><ul><li><h3>Games</h3></li></ul></section>'
            .'<section class="landing-call-to-action"><p><a class="landing-action" href="/go">Go</a></p></section>'
            .'<section class="landing-form"><form data-form="signup"></form></section>'
            .'</article>',
            $rendered->body,
        );
        self::assertSame('<title>Launch</title>', $rendered->head);
        self::assertSame([], $rendered->headers);
    }

    public function testEveryItemOfAListIsShown(): void
    {
        $page = new LandingPage('launch', 'Launch', [
            new Proof([new Testimonial('Great.', 'Alex'), new Testimonial('Fun.', 'Sam')]),
            new Benefits([new Benefit('Games'), new Benefit('Food')]),
            new Faq([new Question('Free?', 'Yes.'), new Question('Where?', 'Here.')]),
        ]);

        self::assertSame(
            '<article class="landing-page"><h1 class="landing-title">Launch</h1>'
            .'<section class="landing-proof"><ul><li><figure><blockquote><p>Great.</p></blockquote><figcaption>Alex</figcaption></figure></li><li><figure><blockquote><p>Fun.</p></blockquote><figcaption>Sam</figcaption></figure></li></ul></section>'
            .'<section class="landing-benefits"><ul><li><h3>Games</h3></li><li><h3>Food</h3></li></ul></section>'
            .'<section class="landing-faq"><details><summary>Free?</summary><p>Yes.</p></details><details><summary>Where?</summary><p>Here.</p></details></section>'
            .'</article>',
            new LandingPageRenderer()->render($page)->body,
        );
    }

    public function testEveryTextIsEscaped(): void
    {
        $page = new LandingPage('launch', 'Tom & "Jerry" <script>', [
            new Hero("<b>'Hi'</b>", '<i>', new Action('<Go>', '/search?q=a&b="c"'), new Image("/a.jpg?'x'", '"Hall"')),
            new Faq([new Question('<q>', '<a>')], '<t>'),
        ], '<d>');
        $rendered = new LandingPageRenderer(classPrefix: 'site"x')->render($page);

        self::assertSame(
            '<article class="site&quot;x-page"><section class="site&quot;x-hero"><h1>&lt;b&gt;&apos;Hi&apos;&lt;/b&gt;</h1><p class="site&quot;x-lead">&lt;i&gt;</p>'
            .'<img src="/a.jpg?&apos;x&apos;" alt="&quot;Hall&quot;"><p><a class="site&quot;x-action" href="/search?q=a&amp;b=&quot;c&quot;">&lt;Go&gt;</a></p></section>'
            .'<section class="site&quot;x-faq"><h2>&lt;t&gt;</h2><details><summary>&lt;q&gt;</summary><p>&lt;a&gt;</p></details></section></article>',
            $rendered->body,
        );
        self::assertSame('<title>Tom &amp; &quot;Jerry&quot; &lt;script&gt;</title><meta name="description" content="&lt;d&gt;">', $rendered->head);
    }

    #[DataProvider('answers')]
    public function testABlankLineStartsAParagraph(string $answer, string $html): void
    {
        $rendered = new LandingPageRenderer()->render(new LandingPage('a', 'A', [new Faq([new Question('Q', $answer)])]));

        self::assertStringContainsString('<summary>Q</summary>'.$html.'</details>', $rendered->body);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function answers(): iterable
    {
        yield 'one line' => ['Yes.', '<p>Yes.</p>'];
        yield 'line breaks' => ["a\nb\r\nc\rd", '<p>a<br>b<br>c<br>d</p>'];
        yield 'paragraphs' => ["a\n\nb", '<p>a</p><p>b</p>'];
        yield 'several blank lines' => ["a\n\n\n\nb", '<p>a</p><p>b</p>'];
        yield 'a line of spaces' => ["a\n \t \nb", '<p>a</p><p>b</p>'];
        yield 'Windows line ends' => ["a\r\n\r\nb\r\nc", '<p>a</p><p>b<br>c</p>'];
        yield 'an indented line' => ["a\n  b", '<p>a<br>  b</p>'];
    }

    public function testALeadKeepsItsBlankLines(): void
    {
        $rendered = new LandingPageRenderer()->render(new LandingPage('a', 'A', [new Hero('H', "a\n\nb")]));

        self::assertStringContainsString('<p class="landing-lead">a<br><br>b</p>', $rendered->body);
    }

    public function testAFormNeedsAnEmbedder(): void
    {
        $this->expectExceptionObject(FormsUnavailable::for('signup'));

        new LandingPageRenderer()->render(new LandingPage('a', 'A', [new Hero('H'), new Form('signup')]));
    }

    public function testAnApplicationSectionIsNotRendered(): void
    {
        $this->expectExceptionObject(UnsupportedSection::for(new Custom()));

        new LandingPageRenderer()->render(new LandingPage('a', 'A', [new Custom()]));
    }

    private function forms(): FormEmbedder
    {
        return new class implements FormEmbedder {
            public function embed(string $form): string
            {
                return '<form data-form="'.$form.'"></form>';
            }
        };
    }
}
