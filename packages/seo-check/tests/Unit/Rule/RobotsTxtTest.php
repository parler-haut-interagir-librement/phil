<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Tests\Unit\Rule;

use Phil\SeoCheck\Bridge\LinkChecker\RobotsTxtChannels;
use Phil\SeoCheck\Rule\DefaultRules;
use Phil\SeoCheck\Rule\Indexing;
use Phil\SeoCheck\Rule\RobotsTxt;
use Phil\SeoCheck\Tests\Support\Pages;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RobotsTxt::class)]
#[CoversClass(RobotsTxtChannels::class)]
#[CoversClass(DefaultRules::class)]
final class RobotsTxtTest extends RuleTestCase
{
    private function robots(): RobotsTxtChannels
    {
        return new RobotsTxtChannels([
            RobotsTxtChannels::DEFAULT_CHANNEL => "User-agent: *\nDisallow: /fr/news/\n",
            'wholesale' => "User-agent: *\nDisallow: /\n",
            'retail' => "User-agent: Googlebot\nDisallow: /\n\nUser-agent: *\nAllow: /\n",
        ]);
    }

    public function testTheRuleHasItsName(): void
    {
        self::assertSame('robots-txt', new RobotsTxt($this->robots())->name());
    }

    public function testEachStorefrontIsHeldToItsOwnRobotsTxt(): void
    {
        $page = Pages::checked(Pages::html(), others: [
            Pages::rendered(Pages::html(), 'https://shop.example.org/fr/news/opening', channel: 'wholesale'),
            Pages::rendered(Pages::html(), 'https://www.example.org/fr/news/opening', channel: 'retail'),
            Pages::rendered(Pages::html(), 'https://kiosk.example.org/fr/news/opening', channel: 'kiosk'),
        ]);

        self::assertSame([
            'error robots-txt.blocked (path=/fr/news/opening, rule=Disallow: /fr/news/) @ /fr/news/opening',
            'error robots-txt.blocked-in-channel (path=/fr/news/opening, rule=Disallow: /, channel=wholesale) @ /fr/news/opening',
        ], self::lines(new RobotsTxt($this->robots()), $page));
    }

    public function testTheCrawlerReadIsChosen(): void
    {
        $page = Pages::checked(Pages::html(), others: [Pages::rendered(Pages::html(), 'https://www.example.org/fr/news/opening', channel: 'retail')], primary: Pages::rendered(Pages::html(), status: 404));
        $robots = new RobotsTxtChannels(['retail' => "User-agent: Googlebot\nDisallow: /\n\nUser-agent: *\nAllow: /\n"], 'Googlebot');

        self::assertSame(['error robots-txt.blocked-in-channel (path=/fr/news/opening, rule=Disallow: /, channel=retail) @ /fr/news/opening'], self::lines(new RobotsTxt($robots), $page));
        self::assertNull($robots->exclusion(Url::fromString('https://www.example.org/'), null));
    }

    public function testAPageKeptAwayCannotHaveItsNoindexRead(): void
    {
        $noindex = Pages::html('<meta name="robots" content="noindex">');
        $page = Pages::checked($noindex, indexable: false, others: [Pages::rendered($noindex, 'https://shop.example.org/fr/news/opening', channel: 'wholesale')]);

        self::assertSame([
            'warning robots-txt.hides-noindex (path=/fr/news/opening, rule=Disallow: /fr/news/) @ /fr/news/opening',
            'warning robots-txt.hides-noindex (path=/fr/news/opening, rule=Disallow: /) @ /fr/news/opening',
        ], self::lines(new RobotsTxt($this->robots()), $page));
    }

    public function testARenderingThatDoesNotAnswerWithASuccessIsLeftOut(): void
    {
        $page = Pages::checked('', others: [
            Pages::rendered(Pages::html(), 'https://example.org/fr/news/a', 302),
            Pages::rendered(Pages::html(), 'https://example.org/fr/news/d', 300),
            Pages::rendered(Pages::html(), 'https://example.org/fr/news/b', 199),
            Pages::rendered(Pages::html(), 'https://example.org/fr/news/c', 299),
        ], primary: Pages::rendered(Pages::html(), status: 404));

        self::assertSame(['error robots-txt.blocked (path=/fr/news/c, rule=Disallow: /fr/news/) @ /fr/news/c'], self::lines(new RobotsTxt($this->robots()), $page));
    }

    public function testTheRuleFollowsIndexingWhenTheRobotsAreGiven(): void
    {
        $names = static fn (array $rules): array => array_map(static fn (object $rule): string => $rule::class, $rules);

        self::assertNotContains(RobotsTxt::class, $names(DefaultRules::create()));

        $rules = $names(DefaultRules::create(robots: $this->robots()));
        $indexing = array_search(Indexing::class, $rules, true);
        self::assertIsInt($indexing);
        self::assertSame($indexing + 1, array_search(RobotsTxt::class, $rules, true));
    }
}
