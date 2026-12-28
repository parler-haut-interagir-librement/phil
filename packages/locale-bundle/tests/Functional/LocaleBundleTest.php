<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Locale;
use Override;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleBundle\Infrastructure\Privacy\LocalePrivacy;
use Phil\LocaleBundle\Tests\Functional\App\ChoiceListener;
use Phil\LocaleBundle\Tests\Functional\App\OwnPorts;
use Phil\LocaleBundle\Tests\Functional\App\TestKernel;
use Phil\LocaleDimensions\Locale as ContentLocale;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: the order of the listeners, the pages, the errors, the fragments, the account, the
 * switcher and the caches.
 */
#[CoversNothing]
final class LocaleBundleTest extends TestCase
{
    private string $phpLocale;

    private ?TestKernel $kernel = null;

    /**
     * The containers of an earlier run may be those of another version of the bundle.
     */
    #[Override]
    public static function setUpBeforeClass(): void
    {
        new Filesystem()->remove(TestKernel::root().'/cache');
    }

    #[Override]
    protected function setUp(): void
    {
        $this->phpLocale = Locale::getDefault();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        Locale::setDefault($this->phpLocale);
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('pages')]
    public function testThePageHasOneLanguageThroughout(string $url, array $server, string $locale, string $formats, string $vary): void
    {
        $client = $this->client();
        $page = $client->request('GET', $url, server: $server);

        $this->assertResponse(200, $client);
        self::assertSame([$locale, $formats, '/'.$locale], [$page->filter('body')->attr('data-request'), $page->filter('body')->attr('data-formats'), $page->filter('body')->attr('data-url')]);
        self::assertSame($locale, $page->filter('html')->attr('lang'));
        self::assertSame('fr' === $locale ? 'Langue' : 'Language', $page->filter('title')->text());
        self::assertSame($vary, implode(', ', array_filter($client->getResponse()->getVary(), is_string(...))));
        self::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertNull($client->getResponse()->headers->get('Set-Cookie'));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string, string, string}>
     */
    public static function pages(): iterable
    {
        $read = 'Cookie, Authorization, Accept-Language';

        yield 'nothing asked' => ['/plain', ['HTTP_ACCEPT_LANGUAGE' => ''], 'fr', 'fr_FR', $read];
        yield 'one language, as Chrome sends it' => ['/plain', ['HTTP_ACCEPT_LANGUAGE' => 'en-CA'], 'en', 'en_CA', $read];
        yield 'the second language' => ['/plain', ['HTTP_ACCEPT_LANGUAGE' => 'de, en;q=0.5'], 'en', 'en_US', $read];
        yield 'the address' => ['/fr', ['HTTP_ACCEPT_LANGUAGE' => 'en-CA'], 'fr', 'fr_CA', 'Accept-Language'];
        yield 'a translated address' => ['/en/about', ['HTTP_ACCEPT_LANGUAGE' => 'fr'], 'en', 'en_US', 'Accept-Language'];
        yield 'ui_locales' => ['/plain?ui_locales=de%20en', ['HTTP_ACCEPT_LANGUAGE' => 'fr'], 'en', 'en_US', 'Accept-Language'];
    }

    /**
     * The firewall runs after the first answer: the translator, the router and the request follow the account.
     */
    public function testTheAccountIsHeardOnceTheFirewallHasRun(): void
    {
        $client = $this->client();
        $this->keep('ada', 'fr');
        $client->loginUser(new InMemoryUser('ada', 'secret', ['ROLE_USER']));
        $page = $client->request('GET', '/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-CA']);

        self::assertSame(['fr', 'fr_CA', '/fr', 'Langue'], [$page->filter('body')->attr('data-request'), $page->filter('body')->attr('data-formats'), $page->filter('body')->attr('data-url'), $page->filter('title')->text()]);
        self::assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));

        $page = $client->request('GET', '/en', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSame('en', $page->filter('html')->attr('lang'));
    }

    /**
     * A lazy firewall reads the session only when the account is asked for.
     */
    public function testALazyFirewallKeepsThePageOfAVisitorPublic(): void
    {
        $client = $this->client('lazy');
        $client->request('GET', '/plain');

        self::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertNull($client->getResponse()->headers->get('Set-Cookie'));

        $this->keep('ada', 'fr');
        $client->loginUser(new InMemoryUser('ada', 'secret', ['ROLE_USER']));
        $page = $client->request('GET', '/plain');

        self::assertSame('fr', $page->filter('html')->attr('lang'));
        self::assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));

        $client->request('GET', '/fr');
        self::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    #[DataProvider('errors')]
    public function testAnErrorPageHasTheLanguageOfTheVisitor(string $method, string $url, int $status, string $locale, bool $hasRoute): void
    {
        $client = $this->client();
        $page = $client->request($method, $url, server: ['HTTP_ACCEPT_LANGUAGE' => 'en-CA']);

        $this->assertResponse($status, $client);
        self::assertSame([$locale, $locale], [$page->filter('html')->attr('lang'), $page->filter('body')->attr('data-request')]);
        self::assertSame('fr' === $locale ? 'Langue' : 'Language', $page->filter('title')->text());
        self::assertContains('Accept-Language', $client->getResponse()->getVary());
        self::assertSame(!$hasRoute || 'en' === $locale, \in_array('Cookie', $client->getResponse()->getVary(), true));
        self::assertSame('fr' === $locale ? 'Français' : 'English', $page->filter('[aria-current]')->text());

        if (!$hasRoute) {
            $target = parse_url($url, \PHP_URL_PATH).'?a=1';
            self::assertSame([$target], $page->filter('nav input[name="_target"]')->each(static fn (Crawler $input): ?string => $input->attr('value')));
        }
    }

    /**
     * @return iterable<string, array{string, string, int, string, bool}>
     */
    public static function errors(): iterable
    {
        yield 'no such address' => ['GET', '/nowhere?a=1', 404, 'en', false];
        yield 'another method' => ['GET', '/locale/choose?a=1', 405, 'en', false];
        yield 'no such content' => ['GET', '/fr/missing', 404, 'fr', true];
        yield 'refused' => ['GET', '/secret', 401, 'en', true];
    }

    public function testAFragmentSpeaksTheLanguageOfThePageUnlessItHasItsOwn(): void
    {
        $client = $this->client();
        $page = $client->request('GET', '/fr?fragment', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA']);

        self::assertSame(['fr fr_CA Langue', 'en en_US Language', 'fr fr_CA Langue'], $page->filter('.fragment')->each(static fn (Crawler $fragment): string => $fragment->text()));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('switchers')]
    public function testTheSwitcherKeepsThePage(string $environment, string $url, array $expected): void
    {
        $client = $this->client($environment);
        $page = $client->request('GET', $url, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        $this->assertResponse(200, $client);
        self::assertSame($expected, $page->filter('nav li')->each(static fn (Crawler $item): string => match (true) {
            0 < $item->filter('a')->count() => $item->filter('a')->attr('hreflang').' '.$item->filter('a')->attr('href'),
            0 < $item->filter('form')->count() => $item->filter('button[type="submit"][name="locale"]')->attr('value').' to '.$item->filter('input[name="_target"]')->attr('value'),
            default => $item->filter('span[aria-current="true"]')->attr('lang').' read',
        }));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function switchers(): iterable
    {
        yield 'an address per language' => ['test', '/fr?b=2&page=1234567&ui_locales=fr', ['fr read', 'en /en?b=2&page=1234567']];
        yield 'translated addresses' => ['test', '/fr/a-propos', ['fr read', 'en /en/about']];
        yield 'one address' => ['test', '/plain?b=2&_locale=fr', ['fr read', 'en to /plain?b=2']];
        yield 'one address, for one language' => ['test', '/fixed', []];
        yield 'an address for one language' => ['test', '/fr/french-only', []];
        yield 'the same, where the router generates nothing' => ['loose', '/fr/french-only', []];
        yield 'the address without a language' => ['test', '/', ['fr /fr', 'en /en']];
        yield 'every choice kept' => ['test', '/fr?remember', ['fr read', 'en to /en?remember=']];
        yield 'a route with its own host' => ['test', 'http://shop.example/shop', ['fr read', 'en to /shop']];
        yield 'a host per language' => ['hosts', 'http://fr.example:8080/plain?b=2', ['fr read', 'en http://en.example:8080/plain?b=2']];
        yield 'a host per language, and an address' => ['hosts', 'https://en.example/en/about', ['fr https://fr.example/fr/a-propos', 'en read']];
    }

    public function testTheHostSaysTheLanguage(): void
    {
        $client = $this->client('hosts');
        $page = $client->request('GET', 'http://en.example/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSame('en', $page->filter('html')->attr('lang'));
        self::assertSame(['Accept-Language'], $client->getResponse()->getVary());

        $client->request('POST', 'http://en.example/locale/choose', ['locale' => 'fr', '_target' => 'http://fr.example/plain'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertSame('http://fr.example/plain', $client->getResponse()->headers->get('Location'));
    }

    /**
     * Every version, the one without a language included, gives the same list.
     */
    public function testTheVersionsOfAPageNameEachOther(): void
    {
        $client = $this->client();
        $lists = [];

        foreach (['/fr', '/en', '/'] as $url) {
            $lists[] = $client->request('GET', $url.'?utm_source=letter&page=2')->filter('head link[rel="alternate"]')->each(static fn (Crawler $link): string => $link->attr('hreflang').' '.$link->attr('href'));
        }

        self::assertSame(array_fill(0, 3, ['fr http://localhost/fr?page=2', 'en http://localhost/en?page=2', 'x-default http://localhost/?page=2']), $lists);
        self::assertSame(['fr', 'en'], $client->request('GET', '/en/about')->filter('head link')->each(static fn (Crawler $link): ?string => $link->attr('hreflang')));
        self::assertCount(0, $client->request('GET', '/plain')->filter('head link'));
    }

    /**
     * Chrome sends one language: when the site does not serve it, the visitor is asked rather than given the default one
     * without a word.
     */
    public function testAVisitorWhoseLanguageIsNotServedIsAskedForOne(): void
    {
        $client = $this->client();
        $german = ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'];
        $page = $client->request('GET', '/plain?b=2', server: $german);

        self::assertSame('fr', $page->filter('html')->attr('lang'));
        self::assertSame(['fr', 'en'], $page->filter('.phil-locale-offer [data-slot="alert"] button[name="locale"]')->each(static fn (Crawler $button): ?string => $button->attr('value')));
        // Each in its own language: whoever is asked may not read the one of the page.
        self::assertSame([
            ['fr', 'Ce site n’est pas offert dans votre langue. Le lire en :', 'Français'],
            ['en', 'This site is not available in your language. Read it in:', 'English'],
        ], $page->filter('.phil-locale-offer li')->each(static fn (Crawler $line): array => [$line->attr('lang'), $line->filter('p')->text(), $line->filter('button')->text()]));

        $client->submit($page->filter('.phil-locale-offer button')->first()->form(), serverParameters: ['HTTP_SEC_FETCH_SITE' => 'same-origin'] + $german);
        self::assertSame('/plain?b=2', $client->getResponse()->headers->get('Location'));

        foreach ([['/plain', $german], ['/en', $german]] as [$url, $server]) {
            self::assertCount(0, $client->request('GET', $url, server: $server)->filter('.phil-locale-offer'));
        }

        $client->getCookieJar()->clear();

        foreach (['en', '', 'de, en;q=0.1'] as $served) {
            self::assertCount(0, $client->request('GET', '/plain', server: ['HTTP_ACCEPT_LANGUAGE' => $served])->filter('.phil-locale-offer'), $served);
        }
    }

    public function testAChoiceIsKeptInTheBrowserAndOnTheAccount(): void
    {
        $client = $this->client();
        $this->reset();
        $this->choose($client, 'en', '/plain?b=2');
        self::assertSame(303, $client->getResponse()->getStatusCode());
        self::assertSame('/plain?b=2', $client->getResponse()->headers->get('Location'));
        self::assertSame('en', $client->getCookieJar()->get('phil_locale')?->getValue());
        self::assertSame('en', $client->request('GET', '/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr'])->filter('html')->attr('lang'));

        $client->loginUser(new InMemoryUser('ada', 'secret', ['ROLE_USER']));
        $this->choose($client, 'en', '/plain');
        $this->choose($client, 'fr', '/plain');
        self::assertSame('fr', $this->accounts()->localeOf('ada'));
        self::assertSame([['en', null], ['en', 'ada'], ['fr', 'ada']], $this->listener()->chosen);
    }

    public function testAListenerThatFailsDoesNotLoseTheChoice(): void
    {
        $client = $this->client();
        $this->listener()->failure = new RuntimeException('Out of order.');
        $this->choose($client, 'en', '/plain');

        self::assertSame('/plain', $client->getResponse()->headers->get('Location'));
        self::assertSame('en', $client->getCookieJar()->get('phil_locale')?->getValue());
    }

    public function testAChoiceThatCannotBeKept(): void
    {
        $client = $this->client();
        $this->choose($client, 'de', '/plain');
        $this->assertResponse(422, $client);

        $client->request('POST', '/locale/choose', [], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->assertResponse(422, $client);

        $client->request('POST', '/locale/choose', ['locale' => ['en']], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->assertResponse(400, $client);

        $client->request('POST', '/locale/choose', ['locale' => 'en'], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        $this->assertResponse(403, $client);
        self::assertNull($client->getCookieJar()->get('phil_locale'));

        $this->choose($client, 'en', 'https://elsewhere.example/');
        self::assertSame('/', $client->getResponse()->headers->get('Location'));
    }

    public function testThePortsOfTheApplicationGoFirst(): void
    {
        $client = $this->client('ported');
        self::assertSame('en', $client->request('GET', '/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr'])->filter('html')->attr('lang'));
        $this->choose($client, 'fr', '/plain');

        $ports = $this->service(OwnPorts::class);
        self::assertInstanceOf(OwnPorts::class, $ports);
        self::assertSame(['member-1' => 'fr'], $ports->kept);
        self::assertSame([], $this->entityManager()->getMetadataFactory()->getAllMetadata());
    }

    public function testTheTableOfTheAccounts(): void
    {
        foreach (['test', 'managers'] as $environment) {
            $this->client($environment);
            $this->reset();
            $validator = new SchemaValidator($this->entityManager());

            self::assertSame([], $validator->validateMapping());
            self::assertTrue($validator->schemaInSyncWithMetadata());
            $this->accounts()->save('ada', ContentLocale::fromString('fr'));
            self::assertSame('fr', $this->accounts()->localeOf('ada'));
        }
    }

    public function testPrivacyRequestsReachTheTable(): void
    {
        $this->client();
        $this->keep('ada', 'fr');
        $this->keep('bob', 'en');
        $module = $this->service(LocalePrivacy::class);
        self::assertInstanceOf(PersonalDataExporter::class, $module);
        self::assertInstanceOf(PersonalDataEraser::class, $module);
        $ada = DataSubject::fromString('ada');

        self::assertSame(['language' => 'fr'], $module->export($ada));
        self::assertEquals($module->erase($ada), $module->erase($ada));
        self::assertSame([], $module->export($ada));
        self::assertSame('en', $this->accounts()->localeOf('bob'));
    }

    public function testWithoutDoctrineNorSecurityTheBrowserKeepsTheChoice(): void
    {
        $client = $this->client('minimal');
        $this->choose($client, 'en', '/plain');

        self::assertSame('en', $client->request('GET', '/plain', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr'])->filter('html')->attr('lang'));
    }

    private function choose(KernelBrowser $client, string $locale, string $target): void
    {
        $client->request('POST', '/locale/choose', ['locale' => $locale, '_target' => $target], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function reset(): void
    {
        self::assertInstanceOf(TestKernel::class, $this->kernel);
        $this->kernel->resetDatabase();
    }

    /**
     * On a table of its own when it holds nobody else yet.
     */
    private function keep(string $account, string $locale): void
    {
        if ('ada' === $account) {
            $this->reset();
        }

        $this->accounts()->save($account, ContentLocale::fromString($locale));
    }

    private function accounts(): AccountLocaleRepository
    {
        $accounts = $this->service(AccountLocaleRepository::class);
        self::assertInstanceOf(AccountLocaleRepository::class, $accounts);

        return $accounts;
    }

    private function listener(): ChoiceListener
    {
        $listener = $this->service(ChoiceListener::class);
        self::assertInstanceOf(ChoiceListener::class, $listener);

        return $listener;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->service('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function service(string $id): object
    {
        self::assertInstanceOf(TestKernel::class, $this->kernel);
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container->get($id);
    }

    private function client(string $environment = 'test'): KernelBrowser
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($environment, false);
        $this->kernel->boot();

        $client = $this->kernel->getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);
        $client->disableReboot();

        return $client;
    }

    private function assertResponse(int $status, KernelBrowser $client): void
    {
        self::assertSame($status, $client->getResponse()->getStatusCode(), strip_tags(substr((string) $client->getResponse()->getContent(), 0, 2000)));
    }
}
