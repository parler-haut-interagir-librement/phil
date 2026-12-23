<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\Photo;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Domain\Quote;
use Phil\PressKitBundle\Infrastructure\Http\PressKitController;
use Phil\PressKitBundle\PhilPressKitBundle;
use Phil\PressKitBundle\Tests\Functional\App\TestKernel;
use Phil\PressKitBundle\Tests\Functional\App\TestKitFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DomCrawler\Crawler;
use ZipArchive;

#[CoversClass(PhilPressKitBundle::class)]
#[CoversClass(PressKitController::class)]
final class PressKitPagesTest extends WebTestCase
{
    private KernelBrowser $browser;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        Clock::set(new MockClock('2026-12-05 12:00:00 UTC'));
        $this->browser = self::createClient();
        $this->browser->catchExceptions(true);
        $this->browser->disableReboot();

        $store = self::getContainer()->get(PressKitStore::class);
        self::assertInstanceOf(PressKitStore::class, $store);
        $store->save(new PressKit(
            'lantern',
            'Lantern <b>',
            true,
            facts: [new Fact('Developer', 'Le Gnome')],
            description: "A game.\nOf lights.",
            logos: [new Logo(TestKitFiles::LOGO, LogoVariant::Dark)],
            photos: [new Photo(TestKitFiles::PHOTO, 'At night')],
            biographies: [new Biography('Ada', 'Writes.', 'Designer', TestKitFiles::PHOTO)],
            releases: [
                new PressRelease('announce', 'Announced', new DateTimeImmutable('2026-10-01 14:00 UTC'), 'Coming.'),
                new PressRelease('launch', 'Out now', new DateTimeImmutable('2026-12-08 14:00 UTC'), 'Out.', new DateTimeImmutable('2026-12-08 14:00 UTC')),
            ],
            quotes: [new Quote('Bright.', 'A paper', 'https://example.com/review')],
            contactEmail: 'press@example.com',
        ));
        $store->save(new PressKit('draft', 'Draft', false, logos: [new Logo(TestKitFiles::LOGO, LogoVariant::Light)]));
        $store->save(new PressKit('heavy', 'Heavy', true, photos: [new Photo(TestKitFiles::HEAVY)]));
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testThePageShowsThePublishedKitWithoutTheReleasesUnderEmbargo(): void
    {
        $crawler = $this->browser->request('GET', '/press/lantern');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        self::assertSame('Lantern <b>', $crawler->filter('title')->text());
        self::assertSame('Lantern <b>', $crawler->filter('h1')->text());
        self::assertSame('/press/lantern/press-kit.zip', $crawler->filter('a.phil-press-kit-archive')->attr('href'));
        self::assertSame('Download the whole press kit (ZIP)', $crawler->filter('a.phil-press-kit-archive')->text());
        self::assertSame('Logo for a dark background', $crawler->filter('.phil-press-kit-logos a')->text());
        self::assertSame('/press/lantern/media/'.TestKitFiles::LOGO, $crawler->filter('.phil-press-kit-logos a')->attr('href'));
        self::assertSame(['Announced'], $crawler->filter('.phil-press-kit-release h3')->each(static fn (Crawler $node): string => $node->text()));
        self::assertStringContainsString('A game.<br>', $crawler->filter('.phil-press-kit-description')->html());
        self::assertSame('Portrait of Ada', $crawler->filter('.phil-press-kit-biography a')->text());
        self::assertSame('mailto:press@example.com', $crawler->filter('.phil-press-kit-contact a')->attr('href'));
    }

    public function testThePageIsTranslated(): void
    {
        $this->browser->request('GET', '/fr/presse/lantern');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('a.phil-press-kit-archive', 'Télécharger toute la trousse de presse (ZIP)');
        self::assertSelectorTextSame('.phil-press-kit-logos a', 'Logo pour fond foncé');
        self::assertSame('fr', $this->browser->getCrawler()->filter('html')->attr('lang'));
    }

    public function testThePageDescribesItsReleasesOutOfEmbargoAsNewsArticles(): void
    {
        $crawler = $this->browser->request('GET', '/fr/presse/lantern');

        $script = $crawler->filter('script[type="application/ld+json"]');
        self::assertCount(1, $script);
        $graph = json_decode($script->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($graph);
        self::assertSame('https://schema.org', $graph['@context']);
        self::assertSame([[
            '@type' => 'NewsArticle',
            '@id' => 'http://localhost/fr/presse/lantern#release-announce',
            'url' => 'http://localhost/fr/presse/lantern#release-announce',
            'mainEntityOfPage' => 'http://localhost/fr/presse/lantern',
            'headline' => 'Announced',
            'datePublished' => '2026-10-01T14:00:00+00:00',
            'articleBody' => 'Coming.',
            'inLanguage' => 'fr',
            'author' => ['@type' => 'Organization', 'name' => 'Lantern <b>'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Lantern <b>'],
        ]], $graph['@graph']);
    }

    public function testTheTextsAreInTheLanguageOfTheKitAndTheHeadingsInThatOfThePage(): void
    {
        $this->save(new PressKit(
            'lanterne',
            'Lanterne',
            true,
            description: 'Un jeu.',
            releases: [new PressRelease('sortie', 'Sortie', new DateTimeImmutable('2026-10-26 00:00', new DateTimeZone('Europe/Paris')), 'Elle sort.')],
            language: 'fr',
        ));

        $crawler = $this->browser->request('GET', '/press/lanterne');

        self::assertSame('fr', $this->languageOf($crawler, '//p[contains(., "Un jeu.")]'));
        self::assertSame('en', $this->languageOf($crawler, '//h2[@id="phil-press-kit-description"]'));
        self::assertSame('fr', $this->languageOf($crawler, '//h3[contains(., "Sortie")]'));
        self::assertSame('2026-10-26', $crawler->filter('.phil-press-kit-release time')->text());
        self::assertSame('2026-10-26', $crawler->filter('.phil-press-kit-release time')->attr('datetime'));
        self::assertStringContainsString('"inLanguage":"fr"', $crawler->filter('script')->text());

        self::assertSame('en', $this->languageOf($this->browser->request('GET', '/press/lantern'), '//p[contains(., "A game.")]'));
    }

    public function testTheLinksOfTheLogosAreAllDifferent(): void
    {
        $this->save(new PressKit('logos', 'Logos', true, logos: [
            new Logo(TestKitFiles::LOGO, LogoVariant::Dark),
            new Logo(TestKitFiles::PHOTO, LogoVariant::Dark),
            new Logo(TestKitFiles::PHOTO, LogoVariant::Light),
            new Logo(TestKitFiles::LOGO, LogoVariant::Dark, 'SVG'),
        ]));

        $links = $this->browser->request('GET', '/press/logos')->filter('.phil-press-kit-logos a')->each(static fn (Crawler $node): string => $node->text());

        self::assertSame(['Logo for a dark background 1', 'Logo for a dark background 2', 'Logo for a light background', 'Logo for a dark background (SVG)'], $links);
    }

    public function testTheCreditAndTheLicenseOfAMediumAreBesideItsLink(): void
    {
        $crawler = $this->browser->request('GET', '/press/lantern');

        self::assertSame('Photo: Ada <X> — CC-BY-4.0', $crawler->filter('.phil-press-kit-photos .phil-press-kit-credit')->text());
        self::assertSame('Photo: Ada <X> — CC-BY-4.0', $crawler->filter('.phil-press-kit-biography .phil-press-kit-credit')->text());
        self::assertSame('All rights reserved', $crawler->filter('.phil-press-kit-logos .phil-press-kit-credit')->text());
        self::assertCount(0, $this->browser->request('GET', '/press/heavy')->filter('.phil-press-kit-credit'));
    }

    public function testTheReleaseIsShownOnceItsEmbargoHasPassed(): void
    {
        Clock::set(new MockClock('2026-12-08 14:00:00 UTC'));

        $crawler = $this->browser->request('GET', '/press/lantern');

        self::assertSame(['Out now', 'Announced'], $crawler->filter('.phil-press-kit-release h3')->each(static fn (Crawler $node): string => $node->text()));
    }

    public function testAKitNotPublishedOrUnknownAnswersNotFound(): void
    {
        foreach (['/press/draft', '/press/nothing', '/press/draft/press-kit.zip', '/press/draft/media/'.TestKitFiles::LOGO, '/press/Lantern'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testTheArchiveHoldsTheKit(): void
    {
        $this->browser->request('GET', '/press/lantern/press-kit.zip');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=lantern-press-kit.zip');
        $response = $this->browser->getInternalResponse();
        self::assertNotSame('', $response->getContent());

        $path = tempnam(sys_get_temp_dir(), 'zip');
        self::assertIsString($path);
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path));
        $names = [];

        for ($index = 0; $index < $zip->count(); ++$index) {
            $names[] = $zip->getNameIndex($index);
        }

        $zip->close();
        unlink($path);

        self::assertSame(['press-kit.md', 'releases/2026-10-01-announce.md', 'logos/01-dark-logo-light.svg', 'photos/01-night.png', 'team/01-night.png'], $names);
    }

    public function testAnArchiveTooHeavyIsAnError(): void
    {
        $this->browser->request('GET', '/press/heavy/press-kit.zip');

        self::assertResponseStatusCodeSame(500);
    }

    public function testAnImageIsShownInlineAndAnSvgDownloaded(): void
    {
        $this->browser->request('GET', '/press/lantern/media/'.TestKitFiles::PHOTO);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=night.png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        self::assertSame('PNG', $this->browser->getResponse()->getContent());

        $this->browser->request('GET', '/press/lantern/media/'.TestKitFiles::LOGO);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=logo-light.svg');
    }

    public function testAMediumTheKitDoesNotNameAnswersNotFound(): void
    {
        $this->browser->request('GET', '/press/lantern/media/'.TestKitFiles::HEAVY);
        self::assertResponseStatusCodeSame(404);

        $this->browser->request('GET', '/press/lantern/media/not-a-uuid');
        self::assertResponseStatusCodeSame(404);
    }

    private function save(PressKit $kit): void
    {
        $store = self::getContainer()->get(PressKitStore::class);
        self::assertInstanceOf(PressKitStore::class, $store);
        $store->save($kit);
    }

    private function languageOf(Crawler $crawler, string $path): ?string
    {
        return $crawler->filterXPath($path.'/ancestor-or-self::*[@lang][1]')->attr('lang');
    }
}
