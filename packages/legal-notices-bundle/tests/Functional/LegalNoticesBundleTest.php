<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Tests\Functional;

use Override;
use Phil\LegalNotices\Contract\BodyRenderer;
use Phil\LegalNoticesBundle\Infrastructure\Body\CachedBody;
use Phil\LegalNoticesBundle\Infrastructure\DependencyInjection\KitSubdirectoryPass;
use Phil\LegalNoticesBundle\Infrastructure\DependencyInjection\LegalNoticesServices;
use Phil\LegalNoticesBundle\Infrastructure\DependencyInjection\TwigExtraExtensionPass;
use Phil\LegalNoticesBundle\Infrastructure\Twig\KitComponents;
use Phil\LegalNoticesBundle\Infrastructure\Twig\LegalNoticesExtension;
use Phil\LegalNoticesBundle\PhilLegalNoticesBundle;
use Phil\LegalNoticesBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The pages rendered by the application's Twig, their tables and badges drawn by the recipes of the PHIL UX kit,
 * installed as the Toolkit would, in a subdirectory of the components or at their root.
 */
#[CoversClass(PhilLegalNoticesBundle::class)]
#[CoversClass(KitSubdirectoryPass::class)]
#[CoversClass(TwigExtraExtensionPass::class)]
#[CoversClass(KitComponents::class)]
#[CoversClass(LegalNoticesExtension::class)]
final class LegalNoticesBundleTest extends WebTestCase
{
    private static string $subdirectory = 'ui';

    private static bool $twigExtra = false;

    #[Override]
    protected function setUp(): void
    {
        self::$subdirectory = 'ui';
        self::$twigExtra = false;
    }

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(self::$twigExtra ? 'test_extra' : 'test', true, self::$subdirectory, self::$twigExtra);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function kits(): iterable
    {
        yield 'the PHIL UX kit in the subdirectory of the Toolkit' => ['ui'];
        yield 'the PHIL UX kit at the root of the components' => [''];
    }

    #[DataProvider('kits')]
    public function testThePartsAreDrawnByTheRecipesOfTheKit(string $subdirectory): void
    {
        $this->useKit($subdirectory);
        $client = self::createClient();

        $client->request('GET', '/privacy');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-slot="badge"][data-variant="default"]', 'In force since 2026-01-01');
        self::assertSelectorCount(1, '[data-slot="table-container"] > table');
        self::assertSelectorCount(1, 'thead[data-slot="table-header"]');
        self::assertSelectorCount(2, 'thead [data-slot="table-head"][scope="col"]');
        self::assertSelectorCount(3, 'tbody [data-slot="table-row"]');
        self::assertSelectorTextSame('tbody [data-slot="table-row"]:first-child [data-slot="table-cell"]:first-child', 'Your account');
        self::assertSelectorTextSame('tbody [data-slot="table-row"]:first-child [data-slot="table-cell"]:last-child', '2 years');

        $client->request('GET', '/legal/history');
        self::assertSelectorTextSame('li [data-slot="badge"]', 'in force');

        $client->request('GET', '/legal/v2');
        self::assertSelectorTextSame('[data-slot="badge"][data-variant="outline"]', 'Takes effect on 2099-01-01');
    }

    /**
     * Every page, in each locale, rendered whole by the recipes of the kit.
     */
    #[DataProvider('kits')]
    public function testEveryPageRendersWithTheKit(string $subdirectory): void
    {
        $this->useKit($subdirectory);
        $client = self::createClient();

        foreach (['', '/fr'] as $prefix) {
            foreach (['/legal', '/legal/history', '/legal/v1', '/legal/v2', '/privacy', '/privacy/history', '/privacy/v1'] as $path) {
                $client->request('GET', $prefix.$path);
                self::assertResponseIsSuccessful($prefix.$path);
                self::assertSelectorExists('main h1');
                self::assertSelectorExists('[data-slot="badge"]');
                self::assertSelectorCount(2, 'footer nav li a');
            }
        }

        $client->request('GET', '/fr/privacy');
        self::assertSelectorTextSame('[data-slot="badge"][data-variant="default"]', 'En vigueur depuis le 2026-01-01');
        self::assertSelectorTextSame('tbody [data-slot="table-row"]:first-child [data-slot="table-cell"]:first-child', 'Votre compte');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function twigExtra(): iterable
    {
        yield 'an application with TwigExtraBundle, its intl and string parts enabled' => [true];
        yield 'an application without TwigExtraBundle' => [false];
    }

    /**
     * Twig holds one extension of twig/intl-extra and one of twig/string-extra, TwigExtraBundle's when the application
     * has it, else the bundle's.
     */
    #[DataProvider('twigExtra')]
    public function testTheListsOfThePagesAreWrittenWithOrWithoutTwigExtraBundle(bool $twigExtra): void
    {
        self::$twigExtra = $twigExtra;
        $client = self::createClient();

        $client->request('GET', '/privacy');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Cookies: _pk_id.*, _pk_ses.*, and _pk_ref.*', (string) $client->getResponse()->getContent());
        self::assertSame($twigExtra, self::getContainer()->has('twig.extension.intl'));
        self::assertSame(!$twigExtra, self::getContainer()->has(LegalNoticesServices::INTL_EXTENSION));
        self::assertSame($twigExtra, self::getContainer()->has('twig.extension.string'));
        self::assertSame(!$twigExtra, self::getContainer()->has(LegalNoticesServices::STRING_EXTENSION));
        self::assertStringContainsString('<a href="/legal">Legal notice</a>', (string) $client->getResponse()->getContent());
    }

    public function testThePagesInEachLocale(): void
    {
        $client = self::createClient();

        $client->request('GET', '/legal');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Language', 'en');
        self::assertSelectorTextSame('h1', 'Legal notice');
        $page = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<strong>Example Inc.</strong>', $page);
        self::assertStringContainsString('Version 1', $page);
        self::assertStringContainsString('In force since 2026-01-01', $page);
        self::assertStringContainsString('Version 2 takes effect on 2099-01-01', $page);
        self::assertStringContainsString('<a href="/legal">Legal notice</a>', $page);
        self::assertStringContainsString('<a href="/privacy">Privacy policy</a>', $page);

        $client->request('GET', '/fr/legal');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Mentions légales');
        $french = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Ce site est publié par <strong>Example Inc.</strong>, 1 Main Street<br>', $french);
        self::assertStringContainsString('Example &lt;Hosting&gt;', $french);
        self::assertStringContainsString('<a href="/fr/privacy">Politique de confidentialité</a>', $french);
        self::assertStringContainsString('En vigueur depuis le 2026-01-01', $french);
    }

    /**
     * The dates of the configuration are UTC days: Twig would otherwise draw them in the default time zone of PHP,
     * where midnight UTC on January 1 is still December 31.
     */
    public function testTheDatesAreTheDaysOfTheConfigurationInAnyTimeZone(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('America/Toronto');

        try {
            $client = self::createClient();

            $client->request('GET', '/legal');
            self::assertStringContainsString('In force since 2026-01-01', (string) $client->getResponse()->getContent());
            self::assertStringContainsString('Version 2 takes effect on 2099-01-01', (string) $client->getResponse()->getContent());

            $client->request('GET', '/legal/history');
            self::assertStringContainsString('2026-01-01', (string) $client->getResponse()->getContent());
            self::assertStringNotContainsString('2025-12-31', (string) $client->getResponse()->getContent());
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function testThePrivacyPolicyListsTheConsentCategories(): void
    {
        $client = self::createClient();

        $client->request('GET', '/privacy');
        self::assertResponseIsSuccessful();
        $page = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Write to privacy@example.com. Audience: Audience measurement.', $page);
        self::assertStringContainsString('Necessary · necessary, set without your consent', $page);
        self::assertStringContainsString('Cookies: _pk_id.*, _pk_ses.*, and _pk_ref.*', $page);
        self::assertStringContainsString('Cookies: PHPSESSID', $page);
        self::assertStringContainsString('How long we keep your information', $page);

        $client->request('GET', '/fr/privacy');
        $french = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Nécessaires · nécessaires, déposés sans votre consentement', $french);
        self::assertStringContainsString('_pk_id.*, _pk_ses.* et _pk_ref.*', $french);
        self::assertStringContainsString('Votre compte', $french);
    }

    public function testATextInAnotherLanguageThanThePageCarriesItsLanguage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/fr/privacy');
        self::assertResponseHeaderSame('Content-Language', 'fr, en');
        self::assertSelectorTextContains('article > div[lang="en"][dir="auto"]', 'Write to privacy@example.com.');
        self::assertSelectorTextSame('dt span[lang="en"]', 'Audience measurement');
        self::assertSelectorTextSame('dd[lang="en"]', 'Pages seen, without a profile.');
        self::assertStringContainsString('<dt><span lang="en" dir="auto">Audience measurement</span> · déposés seulement avec votre consentement</dt>', (string) $client->getResponse()->getContent());

        $client->request('GET', '/fr/privacy/v2');
        self::assertStringContainsString('<p>Ce qui change : <span lang="en" dir="auto">New &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;more&quot;</span></p>', (string) $client->getResponse()->getContent());

        $client->request('GET', '/fr/privacy/history');
        self::assertStringContainsString('<br><span lang="en" dir="auto">New &lt;script&gt;', (string) $client->getResponse()->getContent());

        foreach (['/privacy', '/privacy/v2', '/privacy/history', '/fr/legal'] as $page) {
            $client->request('GET', $page);
            self::assertSelectorNotExists('article [lang], ol [lang]');
        }

        $client->request('GET', '/privacy/v2');
        self::assertStringContainsString('<p>What changed: New &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;more&quot;</p>', (string) $client->getResponse()->getContent());
    }

    public function testAnOldPolicyKeepsItsValuesAndSendsToTheSectionsOfToday(): void
    {
        $client = self::createClient();

        $client->request('GET', '/privacy/v2');

        $page = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Write to 50 % &lt;old&gt;@example.com, at Example Inc.', $page);
        self::assertStringContainsString('<a href="/privacy">The retention periods and the cookies in use today are on the page of the version in force.</a>', $page);
        self::assertSelectorNotExists('article section');

        $client->request('GET', '/privacy');
        self::assertSelectorCount(2, 'article section');
        self::assertStringNotContainsString('in use today', (string) $client->getResponse()->getContent());
    }

    public function testTheHistoryAndTheVersions(): void
    {
        $client = self::createClient();

        $client->request('GET', '/legal/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Versions of the Legal notice');
        self::assertSelectorCount(2, 'ol li');
        self::assertSelectorCount(1, 'li a[aria-current="true"][href="/legal/v1"]');
        self::assertSelectorNotExists('[aria-current="page"]');
        self::assertStringContainsString('A new host.', (string) $client->getResponse()->getContent());

        $client->request('GET', '/legal/v2');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Takes effect on 2099-01-01', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('What changed: A new host.', (string) $client->getResponse()->getContent());

        $client->request('GET', '/fr/legal/v2');
        self::assertResponseIsSuccessful();

        foreach (['/legal/v3', '/legal/v9', '/privacy/v0', '/terms'] as $missing) {
            $client->request('GET', $missing);
            self::assertResponseStatusCodeSame(404, $missing);
        }
    }

    private function useKit(string $subdirectory): void
    {
        if (null === TestKernel::kitDirectory()) {
            self::markTestSkipped('The PHIL UX kit is not installed.');
        }

        self::$subdirectory = $subdirectory;
    }

    public function testTheBodiesAreKeptInTheSystemCache(): void
    {
        self::bootKernel();
        $pool = self::getContainer()->get(LegalNoticesServices::BODY_CACHE);
        self::assertInstanceOf(AdapterInterface::class, $pool);
        $pool->clear();

        $body = self::getContainer()->get(BodyRenderer::class);
        self::assertInstanceOf(CachedBody::class, $body);
        self::assertSame($body->toHtml('markdown', '**a**'), $body->toHtml('markdown', '**a**'));
        self::assertTrue($pool->hasItem(hash('sha256', "markdown\0**a**")));
    }

    public function testTheCheckPasses(): void
    {
        $kernel = self::bootKernel();
        $tester = new CommandTester(new Application($kernel)->find('phil:legal-notices:check'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('The public legal documents lack nothing.', $tester->getDisplay());
        self::assertStringContainsString('unfrozen_placeholder (note): Version 2 in "en" names "${publisher_name}"', $tester->getDisplay());
        self::assertStringNotContainsString('dpo_contact', $tester->getDisplay());

        $freeze = new CommandTester(new Application($kernel)->find('phil:legal-notices:freeze'));
        self::assertSame(0, $freeze->execute(['document' => 'privacy_policy', 'number' => '2']));
        self::assertStringContainsString('dpo_contact: "50 %% <old>@example.com"', $freeze->getDisplay());
        self::assertStringContainsString('publisher_name: "Example Inc."', $freeze->getDisplay());
    }
}
