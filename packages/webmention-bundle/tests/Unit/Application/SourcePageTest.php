<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\Source\Addresses;
use Phil\WebmentionBundle\Application\Source\EntryFacts;
use Phil\WebmentionBundle\Application\Source\SourcePage;
use Phil\WebmentionBundle\Domain\Exception\UnreadablePage;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourcePage::class)]
#[CoversClass(Addresses::class)]
#[CoversClass(EntryFacts::class)]
final class SourcePageTest extends TestCase
{
    public function testAPageWhoseTreeWouldCostTooMuchIsNotRead(): void
    {
        $this->expectExceptionObject(UnreadablePage::tooCostly());

        SourcePage::of('text/html', Web::costlyPage(), Web::url(Web::SOURCE));
    }

    public function testAPlainTextPageIsReadWhateverItHolds(): void
    {
        self::assertTrue(SourcePage::of('text/plain', Web::costlyPage(Web::TARGET), Web::url(Web::SOURCE))->linksTo(Web::url(Web::TARGET)));
    }

    private function page(string $html, string $type = 'text/html'): SourcePage
    {
        return SourcePage::of($type, $html, Web::url(Web::SOURCE));
    }

    #[TestWith(['<a href="https://example.com/post">post</a>'])]
    #[TestWith(['<a href="https://EXAMPLE.com:443/post#comments">post</a>'])]
    #[TestWith(['<a href="//example.com/post">post</a>'])]
    #[TestWith(['<area href=" https://example.com/post ">'])]
    #[TestWith(['<img src="https://example.com/post">'])]
    #[TestWith(['<video src="https://example.com/post"></video>'])]
    #[TestWith(['<audio src="https://example.com/post"></audio>'])]
    #[TestWith(['<video><source src="https://example.com/post"></video>'])]
    #[TestWith(['<iframe src="https://example.com/post"></iframe>'])]
    #[TestWith(['<p><a href=https://example.com/post>unclosed'])]
    #[TestWith(['<a href="https://other.example/">x</a><a href="https://example.com/post">post</a>'])]
    public function testAnHtmlPageLinksToTheTarget(string $html): void
    {
        self::assertTrue($this->page($html)->linksTo(Web::url(Web::TARGET)));
        self::assertTrue($this->page($html, 'application/xhtml+xml')->linksTo(Web::url(Web::TARGET)));
    }

    #[TestWith(['<p>https://example.com/post</p>'])]
    #[TestWith(['<a href="https://example.com/post/2">post</a>'])]
    #[TestWith(['<a href="https://example.com/post?x">post</a>'])]
    #[TestWith(['<link href="https://example.com/post">'])]
    #[TestWith(['<a data-href="https://example.com/post">post</a>'])]
    #[TestWith(['<a href="http://[::1">post</a>'])]
    #[TestWith(['<img srcset="https://example.com/post 1x">'])]
    #[TestWith([''])]
    public function testAnHtmlPageDoesNotLinkToTheTarget(string $html): void
    {
        self::assertFalse($this->page($html)->linksTo(Web::url(Web::TARGET)));
    }

    public function testARelativeLinkIsResolvedAgainstThePage(): void
    {
        $page = SourcePage::of('text/html', '<a href="../post">post</a>', Web::url('https://example.com/notes/1'));

        self::assertTrue($page->linksTo(Web::url(Web::TARGET)));
    }

    public function testALocalTargetIsFound(): void
    {
        self::assertTrue($this->page('<a href="http://localhost:8000/post">post</a>')->linksTo(Web::url('http://localhost:8000/post')));
    }

    public function testAPlainTextPageLinksToTheTargetAsWritten(): void
    {
        self::assertTrue($this->page('See https://example.com/post.', 'text/plain')->linksTo(Web::url(Web::TARGET)));
        self::assertFalse($this->page('See https://example.com/', 'text/plain')->linksTo(Web::url(Web::TARGET)));
        self::assertFalse($this->page('', 'text/plain')->linksTo(Web::url(Web::TARGET)));
        self::assertEquals(new EntryFacts(), $this->page('See https://example.com/post.', 'text/plain')->facts(Web::url(Web::TARGET)));
    }

    #[TestWith(['application/json'])]
    #[TestWith([null])]
    public function testAnotherMediaTypeLinksToNothing(?string $type): void
    {
        $page = SourcePage::of($type, '<a href="https://example.com/post">https://example.com/post</a>', Web::url(Web::SOURCE));

        self::assertFalse($page->linksTo(Web::url(Web::TARGET)));
        self::assertEquals(new EntryFacts(), $page->facts(Web::url(Web::TARGET)));
    }

    public function testThePageWithoutEntryHasNoFacts(): void
    {
        self::assertEquals(new EntryFacts(), $this->page('<div class="h-card"><a class="p-name u-url" href="https://source.example/">Ada</a></div><a href="https://example.com/post">x</a>')->facts(Web::url(Web::TARGET)));
    }

    public function testTheFactsOfAReply(): void
    {
        $html = <<<'HTML'
            <!DOCTYPE html>
            <div class="h-card"><a class="p-name u-url" href="https://other.example/">Not the author</a></div>
            <article class="h-entry">
              <a class="p-author h-card" href="/ada"><img src="/ada.png" alt=""><span class="p-name">Ada  Lovelace</span></a>
              <a class="u-like-of" href="https://other.example/post">liked</a>
              <a class="u-url  u-in-reply-to" href="https://example.com/post#c1">In reply</a>
              <div class="e-content"><p>Very   nice
              post.</p></div>
              <time class="dt-published" datetime="2026-12-01T08:00:00-05:00">December 1</time>
            </article>
            <article class="h-entry"><span class="p-author">Someone else</span></article>
            HTML;

        $facts = $this->page($html)->facts(Web::url(Web::TARGET));

        self::assertSame(MentionKind::Reply, $facts->kind);
        self::assertSame(['name' => 'Ada Lovelace', 'url' => 'https://source.example/ada'], $facts->author?->toArray());
        self::assertSame('Very nice post.', trim((string) preg_replace('/\s+/', ' ', $facts->content)));
        self::assertSame('2026-12-01T13:00:00+00:00', $facts->published?->format(\DATE_ATOM));
    }

    #[TestWith(['u-like-of', MentionKind::Like])]
    #[TestWith(['u-repost-of', MentionKind::Repost])]
    #[TestWith(['u-bookmark-of', MentionKind::Bookmark])]
    #[TestWith(['u-in-reply-to', MentionKind::Reply])]
    public function testTheKindComesFromTheLinkToTheTarget(string $class, MentionKind $kind): void
    {
        $facts = $this->page(\sprintf('<div class="h-entry"><a class="%s" href="https://example.com/post">x</a></div>', $class))->facts(Web::url(Web::TARGET));

        self::assertSame($kind, $facts->kind);
    }

    public function testALinkOfAnotherTargetIsAPlainMention(): void
    {
        $facts = $this->page('<div class="h-entry"><a class="u-like-of" href="https://other.example/">x</a><a class="u-url" href="https://example.com/post">y</a><span class="u-like-of">https://example.com/post</span></div>')->facts(Web::url(Web::TARGET));

        self::assertSame(MentionKind::Mention, $facts->kind);
    }

    public function testAnAuthorAsPlainText(): void
    {
        self::assertSame(['name' => 'Ada', 'url' => null], $this->page('<div class="h-entry"><span class="p-author">Ada</span></div>')->facts(Web::url(Web::TARGET))->author?->toArray());
        self::assertSame(['name' => 'Ada', 'url' => 'https://source.example/ada'], $this->page('<div class="h-entry"><a class="p-author" href="/ada">Ada</a></div>')->facts(Web::url(Web::TARGET))->author?->toArray());
        self::assertSame(['name' => 'Ada', 'url' => 'https://source.example/ada'], $this->page('<div class="h-entry"><span class="p-author h-card"><span class="p-name">Ada</span> <a class="u-url" href="/ada">site</a></span></div>')->facts(Web::url(Web::TARGET))->author?->toArray());
        self::assertSame(['name' => 'Ada site', 'url' => null], $this->page('<div class="h-entry"><span class="p-author h-card">Ada <b>site</b></span></div>')->facts(Web::url(Web::TARGET))->author?->toArray());
        self::assertNull($this->page('<div class="h-entry"><a class="p-author" href="http://10.0.0.1/"> </a></div>')->facts(Web::url(Web::TARGET))->author);
        self::assertNull($this->page('<div class="h-entry">x</div>')->facts(Web::url(Web::TARGET))->author);
    }

    #[TestWith(['<div class="e-content">Content</div><div class="p-summary">Summary</div><span class="p-name">Name</span>', 'Content'])]
    #[TestWith(['<span class="p-name">Name</span><div class="p-content">Content</div>', 'Content'])]
    #[TestWith(['<span class="p-name">Name</span><div class="p-summary">Summary</div>', 'Summary'])]
    #[TestWith(['<span class="p-name">Name</span>', 'Name'])]
    #[TestWith(['<span>None</span>', ''])]
    public function testTheExcerpt(string $inner, string $content): void
    {
        self::assertSame($content, $this->page('<div class="h-entry">'.$inner.'</div>')->facts(Web::url(Web::TARGET))->content);
    }

    #[TestWith(['<time class="dt-published" datetime="2026-12-01">x</time>', '2026-12-01T00:00:00+00:00'])]
    #[TestWith(['<time class="dt-published" datetime=" 2026-12-01 08:30 ">x</time>', '2026-12-01T08:30:00+00:00'])]
    #[TestWith(['<span class="dt-published">2026-12-01T08:30:15.5Z</span>', '2026-12-01T08:30:15+00:00'])]
    #[TestWith(['<span class="dt-published">2026-12-01T08:30:15+0200</span>', '2026-12-01T06:30:15+00:00'])]
    #[TestWith(['<span class="dt-published">yesterday</span>', null])]
    #[TestWith(['<span class="dt-published">2026-12-01 tomorrow</span>', null])]
    #[TestWith(['<span class="dt-published">x2026-12-01</span>', null])]
    #[TestWith(['<span class="dt-published">2026-99-99</span>', null])]
    #[TestWith(['<span>2026-12-01</span>', null])]
    public function testThePublishedDate(string $inner, ?string $published): void
    {
        self::assertSame($published, $this->page('<div class="h-entry">'.$inner.'</div>')->facts(Web::url(Web::TARGET))->published?->format(\DATE_ATOM));
    }

    public function testAddresses(): void
    {
        self::assertSame('https://source.example/a', Addresses::resolve('a', Web::url('https://source.example/b'))?->toString());
        self::assertNull(Addresses::resolve('http://localhost/', Web::url(Web::SOURCE)));
        self::assertSame('http://localhost/', Addresses::resolve('http://localhost/', Web::url(Web::SOURCE), true)?->toString());
        self::assertNull(Addresses::resolve('http://[', Web::url(Web::SOURCE), true));
        self::assertNull(Addresses::resolve('mailto:a@example.com', Web::url(Web::SOURCE), true));
        self::assertSame('https://example.com/post', Addresses::withoutFragment(Web::url('https://example.com/post#a#b')));
    }

    public function testAReplyToAnotherReplyNamesItsParent(): void
    {
        $facts = $this->page('<div class="h-entry"><a class="u-in-reply-to" href="https://example.com/post">post</a> <a class="u-in-reply-to" href="/notes/0#c2">parent</a> <a href="https://example.com/post">post</a></div>')->facts(Web::url(Web::TARGET));

        self::assertSame(MentionKind::Reply, $facts->kind);
        self::assertSame('https://source.example/notes/0#c2', $facts->replyTo?->toString());
    }

    public function testAnEntryAnsweringAnotherPageIsAReply(): void
    {
        $facts = $this->page('<div class="h-entry"><a class="u-in-reply-to" href="https://other.example/notes/9">parent</a> <a href="https://example.com/post">post</a></div>')->facts(Web::url(Web::TARGET));

        self::assertSame(MentionKind::Reply, $facts->kind);
        self::assertSame('https://other.example/notes/9', $facts->replyTo?->toString());
    }

    public function testALinkToTheTargetSaysMoreThanTheParent(): void
    {
        $facts = $this->page('<div class="h-entry"><a class="u-in-reply-to" href="https://other.example/notes/9">parent</a> <a class="u-like-of" href="https://example.com/post">post</a></div>')->facts(Web::url(Web::TARGET));

        self::assertSame(MentionKind::Like, $facts->kind);
        self::assertSame('https://other.example/notes/9', $facts->replyTo?->toString());
    }

    #[TestWith(['<a class="u-in-reply-to" href="https://example.com/post#comments">post</a>', MentionKind::Reply])]
    #[TestWith(['<a class="u-in-reply-to" href="https://source.example/notes/1#top">itself</a>', MentionKind::Mention])]
    #[TestWith(['<a class="u-in-reply-to" href="http://10.0.0.1/">private</a>', MentionKind::Mention])]
    #[TestWith(['<a class="u-in-reply-to" href="http://localhost/notes">local</a>', MentionKind::Mention])]
    #[TestWith(['<a class="u-in-reply-to">no address</a>', MentionKind::Mention])]
    #[TestWith(['<a class="u-repost-of" href="https://other.example/notes/9">repost</a>', MentionKind::Mention])]
    public function testThereIsNoParent(string $link, MentionKind $kind): void
    {
        $facts = $this->page('<div class="h-entry">'.$link.' <a href="https://example.com/post">post</a></div>')->facts(Web::url(Web::TARGET));

        self::assertNull($facts->replyTo);
        self::assertSame($kind, $facts->kind);
    }

    public function testTheFirstParentIsKept(): void
    {
        $facts = $this->page('<div class="h-entry"><a class="u-in-reply-to" href="http://10.0.0.1/">private</a><a class="u-in-reply-to" href="https://other.example/1">one</a><a class="u-in-reply-to" href="https://other.example/2">two</a></div>')->facts(Web::url(Web::TARGET));

        self::assertSame('https://other.example/1', $facts->replyTo?->toString());
    }
}
