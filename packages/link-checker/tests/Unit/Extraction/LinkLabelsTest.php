<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Tests\Unit\Extraction;

use Dom\Element;
use Dom\HTMLDocument;
use Phil\LinkChecker\Extraction\LinkLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkLabels::class)]
final class LinkLabelsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}> the HTML, the label of its first element, what it costs
     */
    public static function labels(): iterable
    {
        yield 'a text' => ['<a href="/">abc</a>', 'abc', 4];
        yield 'texts at every depth, and nothing after the link' => ['<a href="/">a<b><i>b</i></b>c</a>d', 'abc', 8];
        yield 'a comment is no text' => ['<a href="/">a<!--b-->c</a>', 'ac', 5];
        yield 'a title, not read beside a text' => ['<a href="/" title="long">a</a>', 'a', 2];
        yield 'a title' => ['<a href="/" title="abc"></a>', 'abc', 3];
        yield 'a title beside blanks' => ['<a href="/" title="abc"> </a>', 'abc', 5];
        yield 'an image, before the title' => ['<a href="/" title="t"><b><img alt="abc"></b><img alt="d"></a>', 'abc', 6];
        yield 'the first image that has an alternative text' => ['<a href="/"><img><img alt="abc"></a>', 'abc', 5];
        yield 'an image whose alternative text is empty' => ['<a href="/" title="t"><img alt=""><img alt="abc"></a>', '', 2];
        yield 'an image beside a text' => ['<a href="/"><img alt="abc">d</a>', 'd', 3];
        yield 'an element that is no image' => ['<a href="/"><b alt="abc"></b></a>', '', 1];
        yield 'no words' => ['<a href="/"></a>', '', 0];
        yield 'an image of its own' => ['<img alt="abc" title="d">', 'abc', 3];
        yield 'the title of a frame' => ['<iframe title="abc"></iframe>', 'abc', 3];
        yield 'bytes, not characters' => ['<img alt="é">', 'é', 2];
    }

    #[DataProvider('labels')]
    public function testALabelIsReadWithinItsBudgetToTheLast(string $html, string $label, int $cost): void
    {
        $element = $this->first($html);

        $labels = new LinkLabels($cost);
        self::assertSame($label, $labels->of($element));
        self::assertFalse($labels->exhausted);

        if ($cost > 0) {
            $labels = new LinkLabels($cost - 1);
            $labels->of($element);
            self::assertTrue($labels->exhausted);
        }
    }

    public function testAnElementIsReadOnceUntilAnotherIs(): void
    {
        $first = $this->first('<a href="/">ab</a>');
        $second = $this->first('<img alt="cde">');
        $labels = new LinkLabels(6);

        self::assertSame(['ab', 'ab', 'cde', 'cde'], [$labels->of($first), $labels->of($first), $labels->of($second), $labels->of($second)]);
        self::assertFalse($labels->exhausted);
        $labels->of($first);
        self::assertTrue($labels->exhausted);
    }

    public function testNothingIsReadPastTheBudget(): void
    {
        $labels = new LinkLabels(4);

        self::assertSame('ab', $labels->of($this->first('<a href="/">ab<b>cdef</b>gh</a>')));
        self::assertTrue($labels->exhausted);
        self::assertSame('', $labels->of($this->first('<img alt="i">')));
        self::assertTrue($labels->exhausted);
    }

    private function first(string $html): Element
    {
        $element = HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8')->body?->firstElementChild;
        self::assertInstanceOf(Element::class, $element);

        return $element;
    }
}
