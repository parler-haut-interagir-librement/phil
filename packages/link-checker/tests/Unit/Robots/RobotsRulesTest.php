<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Tests\Unit\Robots;

use Phil\LinkChecker\Exception\InvalidOption;
use Phil\LinkChecker\Robots\RobotsRules;
use Phil\LinkChecker\Robots\RobotsTxtPolicy;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RobotsRules::class)]
#[CoversClass(RobotsTxtPolicy::class)]
final class RobotsRulesTest extends TestCase
{
    private const string ROBOTS = <<<'TXT'
        # The rules of the site
        Disallow: /orphan
        User-agent: Googlebot
        Disallow: /google-only

        User-agent: *
        Sitemap: https://example.com/sitemap.xml
        User-Agent: Other
        Disallow: /private
        Allow: /private/public
        disallow: /search?q=*   # searches
        Disallow: /*.pdf$
        Disallow:
        Crawl-delay: 5

        user-agent: PhilLinkChecker
        allow: /drafts/open
        Disallow: /drafts
        TXT;

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function addresses(): iterable
    {
        yield 'a page no rule names' => ['*', '/about', null];
        yield 'a disallowed path' => ['*', '/private/page', 'Disallow: /private'];
        yield 'a longer allow wins' => ['*', '/private/public/page', null];
        yield 'a wildcard in the query' => ['*', '/search?q=dice', 'Disallow: /search?q=*'];
        yield 'the path without its query' => ['*', '/search', null];
        yield 'an anchored end' => ['*', '/files/rules.pdf', 'Disallow: /*.pdf$'];
        yield 'past an anchored end' => ['*', '/files/rules.pdf.html', null];
        yield 'a rule before any group' => ['*', '/orphan', null];
        yield 'a group of another crawler' => ['*', '/google-only', null];
        yield 'robots.txt itself' => ['*', '/robots.txt', null];
        yield 'the group named for the crawler' => ['PhilLinkChecker', '/drafts/1', 'Disallow: /drafts'];
        yield 'not the group of every crawler when one names it' => ['philLinkChecker', '/private/page', null];
        yield 'an allow as long as a disallow' => ['Tie', '/same', null];
    }

    #[DataProvider('addresses')]
    public function testTheLongestMatchingRuleDecides(string $agent, string $path, ?string $exclusion): void
    {
        $robots = self::ROBOTS."\nUser-agent: Tie\nDisallow: /same\nAllow: /same\n";

        self::assertSame($exclusion, RobotsRules::parse($robots, $agent)->exclusion(Url::fromString('https://example.com'.$path)));
    }

    public function testATieKeepsTheAllowWhateverItsPlace(): void
    {
        self::assertNull(RobotsRules::parse("User-agent: *\nAllow: /same\nDisallow: /same\n", 'x')->exclusion(Url::fromString('https://example.com/same')));
        self::assertSame('Disallow: /same/', RobotsRules::parse("User-agent: *\nAllow: /same\nDisallow: /same/\n", 'x')->exclusion(Url::fromString('https://example.com/same/a')));
    }

    public function testAGroupNamedTwiceIsMergedAndTheAgentsOfAGroupShareItsRules(): void
    {
        $rules = RobotsRules::parse("User-agent: a\nUser-agent: b\nDisallow: /one\n\nUser-agent: b\nDisallow: /two\n", 'B');

        self::assertSame('Disallow: /one', $rules->exclusion(Url::fromString('https://example.com/one')));
        self::assertSame('Disallow: /two', $rules->exclusion(Url::fromString('https://example.com/two')));
    }

    public function testOnlyTheFirstBytesAreRead(): void
    {
        $robots = "User-agent: *\n".str_repeat('#', RobotsRules::MAX_BYTES)."\nDisallow: /\n";

        self::assertNull(RobotsRules::parse($robots, 'x')->exclusion(Url::fromString('https://example.com/a')));
    }

    public function testThePolicyReadsTheRobotsOfEachHost(): void
    {
        $policy = new RobotsTxtPolicy(['example.com' => "User-agent: *\nDisallow: /a\n", 'other.example' => "User-agent: PhilLinkChecker\nDisallow: /\n"]);

        self::assertSame('Disallow: /a', $policy->exclusion(Url::fromString('https://example.com/a')));
        self::assertSame('Disallow: /', $policy->exclusion(Url::fromString('https://other.example/b')));
        self::assertNull($policy->exclusion(Url::fromString('https://third.example/a')));
        self::assertNull(new RobotsTxtPolicy(['other.example' => "User-agent: PhilLinkChecker\nDisallow: /\n"], 'Else')->exclusion(Url::fromString('https://other.example/b')));
    }

    public function testAHostNotInLowercaseAsciiIsRefused(): void
    {
        $this->expectExceptionObject(InvalidOption::host('Example.com'));

        new RobotsTxtPolicy(['Example.com' => '']);
    }

    public function testTheLinesMayEndWithACarriageReturnAndTheFieldsBeSpacedOrNot(): void
    {
        $rules = RobotsRules::parse("User-agent: *\rDisallow:/tight\r\nDisallow : /spaced\nDisallow: /exact$\nDisallow: /\n", 'x');

        self::assertSame('Disallow: /tight', $rules->exclusion(Url::fromString('https://example.com/tight/a')));
        self::assertSame('Disallow: /spaced', $rules->exclusion(Url::fromString('https://example.com/spaced')));
        self::assertSame('Disallow: /exact$', $rules->exclusion(Url::fromString('https://example.com/exact')));
        self::assertSame('Disallow: /', $rules->exclusion(Url::fromString('https://example.com/exact/more')));
        self::assertNull($rules->exclusion(Url::fromString('https://example.com/robots.txt')));
    }

    public function testAHostWithMoreThanItsNameIsRefused(): void
    {
        foreach (["example.com\n", 'example.com/'] as $host) {
            try {
                new RobotsTxtPolicy([$host => '']);
                self::fail('The host "'.$host.'" is refused.');
            } catch (InvalidOption $invalidOption) {
                self::assertEquals(InvalidOption::host($host), $invalidOption);
            }
        }
    }
}
