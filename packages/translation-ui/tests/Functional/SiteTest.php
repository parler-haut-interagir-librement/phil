<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional;

use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Tests\Functional\App\TeamTranslationPolicy;
use Phil\TranslationUi\Tests\Unit\Fixture\Logged;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * The public pages of the site, for a translator and for a visitor.
 */
#[CoversNamespace('Phil\TranslationUi')]
final class SiteTest extends ApplicationTestCase
{
    public function testAVisitorNeverKnows(): void
    {
        $page = $this->get('/fr/page', null);

        self::assertSame('Bonjour', $page->filter('h1')->text());
        self::assertCount(0, $page->filter('.phil-translation-mark'));
        self::assertSame(['max-age=60, public', null], [$this->answer()->headers->get('Cache-Control'), $this->answer()->headers->get('Set-Cookie')], 'a cache may keep the page');
        self::assertFalse(TextMarks::isIn((string) $this->answer()->getContent()));
    }

    public function testATranslatorFollowsALinkFromThePage(): void
    {
        $this->turn('1');
        $page = $this->get('/fr/page');

        self::assertSame(200, $this->answer()->getStatusCode(), substr((string) $this->answer()->getContent(), 0, 2000));
        self::assertSame('✎Bonjour', $page->filter('h1')->text());
        self::assertTrue($this->answer()->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($this->answer()->headers->hasCacheControlDirective('public'));
        self::assertSame('Bienvenue', $page->filter('title')->text());
        self::assertSame('For example, Ada', $page->filter('input')->attr('placeholder'));
        self::assertSame(['A large hall', 'Bienvenue', 'For example, Ada'], $page->filter('aside a')->each(static fn (Crawler $link): string => $link->text()));
        self::assertCount(0, $page->filter('a a, label a, h1 + a'));
        self::assertSame('Date', $page->filter('main > p')->last()->text(), 'a domain nobody translates here');
        self::assertCount(4, $page->filter('article .phil-translation-mark'), 'the title, two paragraphs and a caption');

        $text = $this->get((string) $page->filter('h1 a')->attr('href'));
        self::assertSame('hello', $text->filter('code')->text());
        self::assertSame('/fr/page', $text->filter('a')->first()->attr('href'));

        $this->turn('0');
        self::assertSame('Bonjour', $this->get('/fr/page')->filter('h1')->text());
    }

    /**
     * What is translated in a content shows on its page at once; a message waits for its export.
     */
    public function testATranslationOfAContentShowsOnThePage(): void
    {
        $this->translate('fr', 'h1/text', 'Une nouvelle salle');
        self::assertSame('Une nouvelle salle', $this->get('/fr/page', null)->filter('article h2')->text());
        self::assertSame('The hall opens on Monday.', $this->get('/fr/page', null)->filter('article p')->first()->text());
    }

    /**
     * A translator of French sees no mark on what they may not translate.
     */
    public function testAPersonSeesTheMarksOfTheirLanguagesOnly(): void
    {
        $this->turn('1', 'french');
        self::assertGreaterThan(5, $this->get('/fr/page', 'french')->filter('.phil-translation-mark')->count());
        self::assertCount(0, $this->get('/en/page', 'french')->filter('.phil-translation-mark'));
    }

    public function testTheModeIsForThisPersonAndForPages(): void
    {
        self::assertSame(403, $this->post(self::ADMIN.'/page-mode', [SameOriginGuard::FIELD => 'csrf-token', 'on' => '1'], 'reader')->getStatusCode());
        self::assertSame(403, $this->post(self::ADMIN.'/page-mode', [SameOriginGuard::FIELD => 'csrf-token', 'on' => '1'], site: 'cross-site')->getStatusCode());
        $this->turn('1');

        $page = $this->get('/fr/stateless', null);
        self::assertSame(200, $this->answer()->getStatusCode(), 'the session of a stateless page is not opened');
        self::assertSame('Bonjour', $page->filter('h1')->text());
        $this->browser->request('GET', '/fr/sent', server: ['HTTP_ACCEPT' => 'application/json', 'PHP_AUTH_USER' => 'lead', 'PHP_AUTH_PW' => 'test']);
        self::assertSame('{"message":"Bonjour"}', $this->answer()->getContent());
        // Asked for by a browser, JSON is cleaned.
        $this->get('/fr/sent');
        self::assertSame('{"message":"Bonjour"}', $this->answer()->getContent());

        // Another person, in another browser.
        $this->browser->getCookieJar()->clear();
        self::assertSame('Bonjour', $this->get('/fr/page')->filter('h1')->text());
    }

    /**
     * Two thousand lines, more than one buffer of the answer.
     */
    #[DataProvider('files')]
    public function testAFileSentLineByLine(string $type, bool $isMarked): void
    {
        $this->turn('1');
        $this->get('/fr/export.'.$type);
        $sent = $this->browser->getInternalResponse()->getContent();

        self::assertGreaterThan(8192, \strlen($sent));
        self::assertSame($isMarked, TextMarks::isIn($sent));
        self::assertSame(2000, substr_count($sent, 'Bonjour'));
    }

    /**
     * An archive keeps its bytes: the mode is off for what is no page, but the answer says its type too late.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function files(): iterable
    {
        yield 'a CSV file' => ['csv', false];
        yield 'an archive' => ['zip', true];
    }

    /**
     * The mark leaves the finished page: the address is the one of another site then, not when it is read.
     */
    public function testAMarkInTheReturnDoesNotLeadToAnotherSite(): void
    {
        foreach (['0', '1'] as $on) {
            $this->turn($on);
            $page = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text&return=/%F4%8F%BF%B0/evil.example');

            self::assertSame(200, $this->answer()->getStatusCode());
            self::assertSame([], array_filter($page->filter('a')->each(static fn (Crawler $link): string => (string) $link->attr('href')), static fn (string $address): bool => str_contains($address, 'evil')));
        }
    }

    public function testAPageKeptByTheApplicationIsCleaned(): void
    {
        self::assertSame('<p>Bonjour</p>', $this->get('/fr/cached', null)->filter('p')->outerHtml());
        $this->turn('1');
        self::assertSame('<p>Bonjour</p>', $this->get('/fr/cached')->filter('p')->outerHtml());
    }

    /**
     * Whoever comes first, a fragment kept for the visitors never reaches a translator, nor the other way around.
     */
    public function testAFragmentKeptByTwigIsNotForATranslator(): void
    {
        $fragments = $this->kernel->getContainer()->get('test.fragments');
        self::assertInstanceOf(TagAwareCacheInterface::class, $fragments);
        $kept = static fn (string $key): mixed => $fragments->get($key, static function (ItemInterface $item, bool &$save): string {
            $save = false;

            return 'nothing';
        });
        [$first, $second] = [bin2hex(random_bytes(8)), bin2hex(random_bytes(8))];

        $this->turn('1');

        self::assertSame('✎Bonjour', $this->get('/fr/fragment/'.$first)->filter('p')->text());
        self::assertTrue($this->answer()->headers->hasCacheControlDirective('no-store'));
        self::assertSame('nothing', $kept($first), 'what a translator reads is not kept');

        $this->browser->getCookieJar()->clear();

        foreach ([$first, $second] as $key) {
            self::assertSame('Bonjour', $this->get('/fr/fragment/'.$key, null)->filter('p')->text());
            self::assertSame('<p>Bonjour</p>', $kept($key), 'the fragment of the visitors is');
        }

        $this->turn('1');
        $text = $this->get((string) $this->get('/fr/fragment/'.$second)->filter('p a')->attr('href'));

        self::assertSame('hello', $text->filter('code')->text());
        self::assertSame('<p>Bonjour</p>', $kept($second));
    }

    public function testTheScreenOfTheBundleOpensTheSameContents(): void
    {
        $this->get('/translate/article:1/fr');
        self::assertContains($this->answer()->getStatusCode(), [200, 302, 303], substr((string) $this->answer()->getContent(), 0, 1500));
    }

    /**
     * The profiler decorates the translator too, and collects its messages.
     */
    public function testWithTheProfiler(): void
    {
        $this->tearDown();
        $this->boot('profiled');
        $this->turn('1');
        $page = $this->get('/fr/page');

        self::assertSame(200, $this->answer()->getStatusCode(), substr((string) $this->answer()->getContent(), 0, 2000));
        self::assertSame('✎Bonjour', $page->filter('h1')->text());
        self::assertTrue($this->answer()->headers->has('X-Debug-Token'));
        self::assertFalse(TextMarks::isIn((string) $this->answer()->getContent()));
    }

    public function testASiteWithoutThePageMode(): void
    {
        $this->tearDown();
        $this->boot('plain');

        self::assertSame('Bonjour', $this->get('/fr/page')->filter('h1')->text());
        self::assertCount(0, $this->get(self::ADMIN.'/')->filter('form'));
        self::assertSame(200, $this->answer()->getStatusCode());
        self::assertSame(404, $this->post(self::ADMIN.'/page-mode', [SameOriginGuard::FIELD => 'csrf-token', 'on' => '1'])->getStatusCode());
        $this->get(self::ADMIN.'/documents/article:1/fr/preview');
        self::assertSame(200, $this->answer()->getStatusCode());
    }

    /**
     * The policy of an application needs its translator, which needs the policy.
     */
    public function testThePolicyMayNeedTheTranslator(): void
    {
        $policy = $this->kernel->getContainer()->get('test.policy');

        self::assertInstanceOf(TeamTranslationPolicy::class, $policy);
        self::assertSame('Bonjour', $policy->translator->trans('hello', [], null, 'fr'));
    }

    public function testNothingIsWrittenInTheLogs(): void
    {
        $this->turn('1');
        $this->get('/fr/page');
        $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text');
        $logger = $this->kernel->getContainer()->get('logger');
        self::assertInstanceOf(Logged::class, $logger);

        self::assertSame([], array_values(array_filter($logger->lines, static fn (array $line): bool => !\in_array($line[0], ['debug', 'info'], true))));
        self::assertSame([], $this->translations()->records('article:1', LanguageTag::of('fr')), 'reading prepares nothing');
    }

    private function turn(string $on, string $user = 'lead'): void
    {
        $form = $this->get(self::ADMIN.'/', $user)->filter('form')->first();
        self::assertSame(303, $this->send($form, '', ['on' => $on], $user)->getStatusCode());
    }
}
