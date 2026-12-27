<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use Phil\GlossaryBundle\Tests\Unit\Fixture\FixedUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlossaryLinker::class)]
final class GlossaryLinkerTest extends TestCase
{
    private const string ISBN = '<a class="glossary-term" href="/fr/glossary#isbn" data-glossary-term="isbn"><abbr title="International Standard Book Number">%s</abbr></a>';

    private const string ISBN13 = '<a class="glossary-term" href="/fr/glossary#isbn-13" data-glossary-term="isbn-13">%s</a>';

    /**
     * @param list<string> $except
     */
    private function link(string $html, ?GlossaryLinker $linker = null, array $except = []): string
    {
        return ($linker ?? new GlossaryLinker(new FixedUrls()))->link($html, TermMatcher::linking(Entries::library()), GlossaryScope::of('default', 'fr'), $except);
    }

    public function testTheFirstSpellingOfEachTermIsLinked(): void
    {
        $html = '<p>Vérifiez l’ISBN-13 avant de saisir l’ISBN. L’ISBN encore, et l’ISBN-13.</p>';

        self::assertSame(
            '<p>Vérifiez l’'.\sprintf(self::ISBN13, 'ISBN-13').' avant de saisir l’'.\sprintf(self::ISBN, 'ISBN').'. L’ISBN encore, et l’ISBN-13.</p>',
            $this->link($html),
        );
    }

    public function testADecomposedTextIsLinkedAsWritten(): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create('ecole', 'École', 'A school.')]);

        self::assertSame(
            "<p>L’<a class=\"glossary-term\" href=\"/fr/glossary#ecole\" data-glossary-term=\"ecole\">e\u{301}cole</a> d’e\u{301}te\u{301}</p>",
            new GlossaryLinker(new FixedUrls())->link("<p>L’e\u{301}cole d’e\u{301}te\u{301}</p>", $matcher, GlossaryScope::of('default', 'fr')),
        );
    }

    public function testEverySpellingIsLinkedWhenAsked(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), firstOnly: false);

        self::assertSame(\sprintf(self::ISBN, 'ISBN').' et '.\sprintf(self::ISBN, 'isbns'), $this->link('ISBN et isbns', $linker));
    }

    public function testTheMostLinksOfAText(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), firstOnly: false, maxLinks: 2);

        self::assertSame(\sprintf(self::ISBN, 'ISBN').' '.\sprintf(self::ISBN, 'ISBN').' ISBN', $this->link('ISBN ISBN ISBN', $linker));
    }

    public function testNoLinkAtAllWhenTheMostIsZero(): void
    {
        self::assertSame('ISBN', $this->link('ISBN', new GlossaryLinker(new FixedUrls(), maxLinks: 0)));
    }

    public function testAnExceptedTermIsNotLinkedAndStillTakesItsText(): void
    {
        self::assertSame('ISBN-13 et '.\sprintf(self::ISBN, 'ISBN'), $this->link('ISBN-13 et ISBN', except: ['isbn-13']));
    }

    public function testSkippedElementsAreNotRead(): void
    {
        $html = '<h2>ISBN</h2><a href="/x">ISBN</a><code>ISBN</code><p data-glossary="off">ISBN</p><p>ISBN</p>';

        self::assertSame('<h2>ISBN</h2><a href="/x">ISBN</a><code>ISBN</code><p data-glossary="off">ISBN</p><p>'.\sprintf(self::ISBN, 'ISBN').'</p>', $this->link($html));
    }

    public function testTheApplicationNamesTheSkippedElements(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), skipped: ['P']);

        self::assertSame('<p>ISBN</p><h2>'.\sprintf(self::ISBN, 'ISBN').'</h2>', $this->link('<p>ISBN</p><h2>ISBN</h2>', $linker));
    }

    public function testATermIsLinkedAcrossRunsOnlyOnce(): void
    {
        self::assertSame('<p>'.\sprintf(self::ISBN, 'ISBN').'</p><p>ISBN</p>', $this->link('<p>ISBN</p><p>ISBN</p>'));
    }

    public function testTheTextAsWrittenIsKept(): void
    {
        $html = 'Le R&amp;D.';

        self::assertSame('Le <a class="glossary-term" href="/fr/glossary#r-d" data-glossary-term="r-d">R&amp;D</a>.', $this->link($html));
    }

    public function testALongTextIsLeftAsItIs(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), maxLength: 4);

        self::assertSame('ISBN ', $this->link('ISBN ', $linker));
        self::assertSame(\sprintf(self::ISBN, 'ISBN'), $this->link('ISBN', $linker));
    }

    public function testATextThatIsNotUtf8IsLeftAsItIs(): void
    {
        self::assertSame("ISBN \xFF", $this->link("ISBN \xFF"));
    }

    public function testAnEmptyGlossaryLeavesTheText(): void
    {
        self::assertSame('ISBN', new GlossaryLinker(new FixedUrls())->link('ISBN', TermMatcher::linking([]), GlossaryScope::of('default', 'fr')));
    }

    public function testWithoutAnAddressATermIsMarked(): void
    {
        $linker = new GlossaryLinker(new FixedUrls('javascript:alert(1)'));

        self::assertSame(
            '<abbr class="glossary-term" data-glossary-term="isbn" title="International Standard Book Number">ISBN</abbr> <span class="glossary-term" data-glossary-term="banq">BAnQ</span>',
            $this->link('ISBN BAnQ', $linker),
        );
    }

    public function testTheMarkEscapesWhatItWrites(): void
    {
        $entry = GlossaryEntry::create('quote', 'Quote', 'Said.', expansion: 'A "said" <thing> & more');
        $mark = new GlossaryLinker(new FixedUrls('/g?a=1&b="2"#quote'))->mark($entry, GlossaryScope::of('default', 'en'), 'Quote');

        self::assertSame('<a class="glossary-term" href="/g?a=1&amp;b=&quot;2&quot;#quote" data-glossary-term="quote"><abbr title="A &quot;said&quot; &lt;thing&gt; &amp; more">Quote</abbr></a>', $mark);
    }

    public function testASingleLinkIsAllowed(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), firstOnly: false, maxLinks: 1);

        self::assertSame(\sprintf(self::ISBN, 'ISBN').' ISBN', $this->link('ISBN ISBN', $linker));
    }

    public function testTheMostLinksIsReachedAcrossRuns(): void
    {
        $linker = new GlossaryLinker(new FixedUrls(), maxLinks: 1);

        self::assertSame(\sprintf(self::ISBN, 'ISBN').' <em>BAnQ</em>', $this->link('ISBN <em>BAnQ</em>', $linker));
    }

    public function testTheMarkEscapesQuotesAsHtml5Does(): void
    {
        $entry = GlossaryEntry::create('quote', 'Quote', 'Said.', expansion: 'It\'s "said"');

        self::assertSame(
            '<abbr class="glossary-term" data-glossary-term="quote" title="It&apos;s &quot;said&quot;">Quote</abbr>',
            new GlossaryLinker(new FixedUrls('javascript:x'))->mark($entry, GlossaryScope::of('default', 'en'), 'Quote'),
        );
    }
}
