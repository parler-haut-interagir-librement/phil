<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Domain;

use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Html;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Html::class)]
final class HtmlTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function written(): iterable
    {
        $kept = '<h2>a</h2><p lang="fr" dir="ltr">b <strong>c</strong><br /><em>d</em></p><ul><li>e</li></ul><ol start="2"><li>f</li></ol><blockquote>g</blockquote><pre><code>h</code></pre><table><thead><tr><th scope="col">i</th></tr></thead><tbody><tr><td colspan="2">j</td></tr></tbody></table>';
        yield 'what an author writes' => [$kept, $kept];
        yield 'an image' => ['<img src="https://ada.example/a.png" alt="Ada" width="3" height="2">', '<img src="https://ada.example/a.png" alt="Ada" width="3" height="2" />'];
        yield 'links' => ['<a href="https://ada.example/?a=1&b=2" title="t">a</a> <a href="mailto:ada@ada.example">b</a>', '<a href="https://ada.example/?a&#61;1&amp;b&#61;2" title="t">a</a> <a href="mailto:ada&#64;ada.example">b</a>'];
        yield 'addresses that are not absolute' => ['<a href="/a">a</a><a href="//ada.example/">b</a><a href="#c">c</a>', '<a>a</a><a>b</a><a>c</a>'];
        yield 'addresses that run' => ['<a href="javascript:alert(1)">a</a><a href="&#1;java&#10;script:alert(1)">b</a><a href="data:text/html,x">c</a><img src="data:image/png;base64,AA" alt="d">', '<a>a</a><a>b</a><a>c</a><img alt="d" />'];
        yield 'scripts and styles' => ['<p onclick="x()" class="y" id="z" style="color:red">a</p><script>b</script><style>c</style><iframe src="https://ada.example/">d</iframe><form>e</form><svg><script>f</script></svg>', '<p>a</p>'];
        yield 'what only wraps' => ['<h1>a</h1><div><span>b</span></div><section>c</section>', 'abc'];
        yield 'tags left open' => ['<p>a <b>b', '<p>a <b>b</b></p>'];
        yield 'invisible characters' => ["a\u{202E}\u{1}b&#x202E;&#1;c\r\nd", "abc\nd"];
        yield 'the end of a CDATA section' => ['a ]]> b', 'a ]]&gt; b'];
        yield 'one image and no word' => ['<p><img src="https://ada.example/a.png"></p>', '<p><img src="https://ada.example/a.png" /></p>'];
        yield 'an image without its address' => ['<p><img src="a.png"></p>', null];
        yield 'an empty paragraph' => ['<p>&nbsp; <br></p>', null];
        yield 'a digit' => ['<p>0</p>', '<p>0</p>'];
        yield 'only a script' => ['<script>a</script>', null];
        yield 'blanks' => [" \n", null];
    }

    #[DataProvider('written')]
    public function testWhatIsKept(string $html, ?string $expected): void
    {
        $safe = Html::optional($html, 1000);
        self::assertSame($expected, $safe);
        self::assertSame($expected, Html::optional($safe, 1000), 'given back, it does not change');
    }

    public function testTheBoundHoldsBeforeAndAfter(): void
    {
        self::assertNull(Html::optional(null, 1));
        self::assertSame('ééé', Html::optional('ééé', 3));
        self::assertRefused(Refusal::Text, static fn (): ?string => Html::optional('éééé', 3), ['%max%' => 3]);
        self::assertRefused(Refusal::Text, static fn (): ?string => Html::optional('a & b', 5), ['%max%' => 5]);
        self::assertRefused(Refusal::Text, static fn (): ?string => Html::optional("\xFF", 5), ['%max%' => 5]);
    }

    /**
     * Past 20,000 bytes, the sanitizer would cut the text by itself.
     */
    public function testALongTextIsWhole(): void
    {
        $html = str_repeat('<p>é</p>', 10_000);
        self::assertSame($html, Html::optional($html, 100_000));
    }
}
