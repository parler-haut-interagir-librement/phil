<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Version;
use Phil\EasyReadBundle\Infrastructure\Twig\EasyReadExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The validated version beside its source: found by the runtime, shown in its language with its heading, its
 * paragraphs and lines, and the logo only where it may stand; every word of the template comes from the translations.
 */
#[CoversClass(EasyReadExtension::class)]
final class EasyReadExtensionTest extends TestCase
{
    private const string ROOT = __DIR__.'/../../..';

    private EasyRead $easyRead;

    private ContentRef $page;

    #[Override]
    protected function setUp(): void
    {
        $this->easyRead = new EasyRead(new InMemoryEasyReadStore(), new MockClock(new DateTimeImmutable('2026-06-01 12:00:00 UTC')));
        $this->page = new ContentRef('page', '7');
    }

    public function testTheCurrentVersionIsTheValidatedOneWrittenFromTheSourceAsItStands(): void
    {
        $version = $this->validated(Level::EasyRead, 'fr', "Vous recevez une lettre.\nLisez-la.");
        $extension = new EasyReadExtension($this->easyRead);

        self::assertSame($version->id, $extension->current('page', '7', 'easy-read', 'fr')?->id);
        self::assertSame($version->id, $extension->current('page', '7', Level::EasyRead, 'fr', 'r1')?->id);
        self::assertNull($extension->current('page', '7', Level::EasyRead, 'fr', 'r2'));
        self::assertNull($extension->current('page', '7', 'plain-language', 'fr'));
        self::assertNull($extension->current('page', '8', 'easy-read', 'fr'));
        self::assertNull($extension->logo());
        self::assertSame('/logo.svg', new EasyReadExtension($this->easyRead, '/logo.svg')->logo());
    }

    public function testAnEasyReadVersionIsShownInItsLanguageWithTheLogo(): void
    {
        $version = $this->validated(Level::EasyRead, 'fr', "Vous recevez une lettre.\nLisez-la.\n\n\n\nGardez <la> lettre.");
        $html = $this->render($version, '/images/logo.svg', 3);

        self::assertSame(
            '<section class="phil-easy-read phil-easy-read--easy-read" lang="fr" aria-labelledby="phil-easy-read-'.$version->id.'">'
            ."\n    <h3 id=\"phil-easy-read-".$version->id.'">Facile à lire</h3>'
            ."\n    <img class=\"phil-easy-read__logo\" src=\"/images/logo.svg\" alt=\"Logo facile à lire : des lecteurs à qui ce texte s’adresse l’ont vérifié\">"
            ."\n    <p>Vous recevez une lettre.<br />\nLisez-la.</p>"
            ."\n    <p>Gardez &lt;la&gt; lettre.</p>"
            ."\n</section>",
            trim($html),
        );
    }

    public function testAPlainLanguageVersionNeverCarriesTheLogo(): void
    {
        $version = $this->validated(Level::PlainLanguage, 'en', 'Read the letter.');
        $html = $this->render($version, '/images/logo.svg');

        self::assertStringContainsString('<h2 id="phil-easy-read-'.$version->id.'">Plain language</h2>', $html);
        self::assertStringContainsString('lang="en"', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testWithoutAnAddressTheLogoIsLeftOut(): void
    {
        self::assertStringNotContainsString('<img', $this->render($this->validated(Level::EasyRead, 'fr', 'Lisez la lettre.'), null));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    #[DataProvider('locales')]
    public function testEveryKeyIsTranslatedInBothLanguages(string $locale): void
    {
        $english = require self::ROOT.'/translations/phil_easy_read.en.php';
        $translations = require self::ROOT.'/translations/phil_easy_read.'.$locale.'.php';

        self::assertIsArray($english);
        self::assertIsArray($translations);
        self::assertSame(array_keys($english), array_keys($translations));
        self::assertNotContains('', $translations);
    }

    public function testTheTemplateWritesNoTextOfItsOwn(): void
    {
        $source = (string) file_get_contents(self::ROOT.'/templates/version.html.twig');
        $markup = preg_replace(['/\{#.*?#\}/s', '/\{\{.*?\}\}/s', '/\{%.*?%\}/s', '/<[^>]*>/s'], '', $source);

        self::assertSame('', trim((string) $markup));
    }

    private function render(Version $version, ?string $logo, ?int $heading = null): string
    {
        $translator = new Translator('en');
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', self::ROOT.'/translations/phil_easy_read.'.$locale.'.php', $locale, 'phil_easy_read');
        }

        $loader = new FilesystemLoader();
        $loader->addPath(self::ROOT.'/templates', 'PhilEasyRead');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new AttributeExtension(EasyReadExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([EasyReadExtension::class => fn (): EasyReadExtension => new EasyReadExtension($this->easyRead, $logo)]));

        return $twig->render('@PhilEasyRead/version.html.twig', null === $heading ? ['version' => $version] : ['version' => $version, 'heading' => $heading]);
    }

    private function validated(Level $level, string $locale, string $text): Version
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', $level, $locale, new Audience('Parents', ['Phrases longues']), $text);
        $this->easyRead->submit($version->id, array_fill_keys($this->easyRead->check($version->id)->rules(), 'Gardé.'));
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, true);

        return Level::EasyRead === $level ? $this->easyRead->review('zoé', $version->id, ReviewerRole::Panel, true) : $this->easyRead->version($version->id);
    }
}
