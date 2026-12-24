<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelMe::class)]
final class RelMeTest extends TestCase
{
    public function testTheLinksOfAPage(): void
    {
        $html = <<<'HTML'
            <!doctype html>
            <html><head>
            <link rel="me" href="https://social.example/@ana">
            <link rel="stylesheet" href="/style.css">
            </head><body>
            <a href="/about" rel="ME noopener">About</a>
            <a href="https://other.example/" rel="nofollow">Other</a>
            <a href="https://social.example/@ana" rel="me">Again</a>
            <a rel="me">No address</a>
            <a href="http://127.0.0.1/" rel="me">Private</a>
            <a href="http://[" rel="me">Broken</a>
            <a href="https://tabs.example/" rel="	me
            ">Tabs</a>
            <a href="https://names.example/" rel="mention">Mention</a>
            </body></html>
            HTML;

        self::assertSame(
            ['https://social.example/@ana', 'https://blog.example/about', 'https://tabs.example/'],
            array_map(static fn (Url $url): string => $url->toString(), RelMe::links($html, Url::fromString('https://blog.example/post/1'))),
        );
    }

    public function testAnEmptyPage(): void
    {
        self::assertSame([], RelMe::links('', Url::fromString('https://blog.example/')));
        self::assertSame([], RelMe::links('<p>Nothing</p>', Url::fromString('https://blog.example/')));
    }

    public function testAPageWhoseTreeWouldCostTooMuchHasNoLinks(): void
    {
        $formats = implode('', array_map(static fn (int $number): string => '<b a='.$number.'>', range(1, 250)));

        self::assertSame([], RelMe::links('<p><a rel="me" href="/ana">Me</a>'.$formats.str_repeat('<p>x', 1700), Url::fromString('https://blog.example/')));
    }

    public function testALinkBack(): void
    {
        $page = Url::fromString('https://blog.example/');
        $html = '<a rel="me" href="https://site.example/members/ana">Me</a>';

        self::assertTrue(RelMe::linksBack($html, $page, Url::fromString('https://SITE.example/members/ana')));
        self::assertFalse(RelMe::linksBack($html, $page, Url::fromString('https://site.example/members/bo')));
        self::assertFalse(RelMe::linksBack('<a href="https://site.example/members/ana">Me</a>', $page, Url::fromString('https://site.example/members/ana')));
    }

    public function testTheHtmlIsReadUpToItsBound(): void
    {
        $page = Url::fromString('https://blog.example/');
        $link = '<a rel="me" href="https://site.example/ana">Me</a>';
        $padding = str_repeat(' ', RelMe::MAX_BYTES - \strlen($link));

        self::assertTrue(RelMe::linksBack($padding.$link, $page, Url::fromString('https://site.example/ana')));
        self::assertFalse(RelMe::linksBack($padding.str_repeat(' ', \strlen($link) - 5).$link, $page, Url::fromString('https://site.example/ana')));
    }

    public function testTheLinksAreBounded(): void
    {
        $html = '';

        for ($i = 0; $i < RelMe::MAX_LINKS + 10; ++$i) {
            $html .= '<a rel="me" href="https://site.example/'.$i.'">x</a>';
        }

        $html .= '<link rel="me" href="https://site.example/head">';

        $links = RelMe::links($html, Url::fromString('https://blog.example/'));

        self::assertCount(RelMe::MAX_LINKS, $links);
        self::assertSame('https://site.example/499', $links[499]->toString());
    }

    public function testTheLinksAreBoundedAcrossTheTwoElements(): void
    {
        $html = '<link rel="me" href="https://site.example/head"><a href="https://site.example/plain">x</a>';

        for ($i = 0; $i < RelMe::MAX_LINKS; ++$i) {
            $html .= '<a rel="me" href="https://site.example/'.$i.'">x</a>';
        }

        $links = RelMe::links($html, Url::fromString('https://blog.example/'));

        self::assertCount(RelMe::MAX_LINKS, $links);
        self::assertSame('https://site.example/head', $links[0]->toString());
        self::assertSame('https://site.example/498', $links[499]->toString());
    }
}
