<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Integration;

use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Integration\Twig\GlossaryExtension;
use Phil\GlossaryBundle\Tests\Unit\Fixture\CountingSource;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use Phil\GlossaryBundle\Tests\Unit\Fixture\FixedUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(GlossaryExtension::class)]
final class GlossaryExtensionTest extends TestCase
{
    private function extension(): GlossaryExtension
    {
        $urls = new FixedUrls();
        $source = new CountingSource(['default.fr' => Entries::library(), 'default.en' => [Entries::library()[1]], 'rules.fr' => [Entries::library()[0]]]);

        return new GlossaryExtension(new Glossary($source, $urls, new GlossaryLinker($urls), new SpellingCheck()), 'fr');
    }

    private function twig(GlossaryExtension $extension, string $template): Environment
    {
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 3).'/templates', 'PhilGlossary');

        $loader = new ChainLoader([new ArrayLoader(['page' => $template]), $files]);
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(GlossaryExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([GlossaryExtension::class => static fn (): GlossaryExtension => $extension]));

        return $twig;
    }

    public function testTheLocaleIsTheDefaultUntilSymfonySetsIt(): void
    {
        $extension = $this->extension();

        self::assertSame('fr', $extension->getLocale());
        self::assertCount(4, $extension->entries());
        $extension->setLocale('en');
        self::assertSame('en', $extension->getLocale());
        self::assertCount(1, $extension->entries());
        self::assertCount(4, $extension->entries(locale: 'fr'));
        self::assertCount(1, $extension->entries('rules', 'fr'));
    }

    public function testTheFunctions(): void
    {
        $extension = $this->extension();

        self::assertSame('<a class="glossary-term" href="/fr/glossary#banq" data-glossary-term="banq">BAnQ</a>', $extension->term('banq'));
        self::assertSame('&lt;nothing&gt;', $extension->term('nothing', '<nothing>'));
        self::assertSame('nothing', $extension->term('nothing'));
        self::assertSame('/fr/glossary#isbn-13', $extension->url(Entries::library()[1]));
        self::assertSame('/en/glossary#isbn-13', $extension->url(Entries::library()[1], locale: 'en'));
        self::assertStringContainsString('"@id":"/fr/glossary#isbn"', $extension->jsonLd('Glossaire', '/fr/glossary'));
        self::assertStringContainsString('"inLanguage":"fr"', $extension->jsonLd('Glossaire'));
        self::assertStringContainsString('ISBN-13', $extension->link('ISBN-13', locale: 'en'));
        self::assertStringEndsWith('ISBN</abbr></a>-13', $extension->link('ISBN-13', 'rules'));
        self::assertSame('ISBN-13', $extension->link('ISBN-13', except: ['isbn-13']));
    }

    public function testTheFilterEscapesATextNotMarkedSafe(): void
    {
        $twig = $this->twig($this->extension(), '{{ text|glossary_link }}|{{ text|e|glossary_link }}|{{ "<b>ISBN</b>"|raw|glossary_link }}');

        self::assertSame(
            '&lt;i&gt;<a class="glossary-term" href="/fr/glossary#isbn" data-glossary-term="isbn"><abbr title="International Standard Book Number">ISBN</abbr></a>&lt;/i&gt;'
            .'|&lt;i&gt;<a class="glossary-term" href="/fr/glossary#isbn" data-glossary-term="isbn"><abbr title="International Standard Book Number">ISBN</abbr></a>&lt;/i&gt;'
            .'|<b><a class="glossary-term" href="/fr/glossary#isbn" data-glossary-term="isbn"><abbr title="International Standard Book Number">ISBN</abbr></a></b>',
            $twig->render('page', ['text' => '<i>ISBN</i>']),
        );
    }

    public function testThePage(): void
    {
        $html = $this->twig($this->extension(), '{{ glossary_page(context: {title: "Glossaire"}) }}')->render('page');

        self::assertStringContainsString('<section class="glossary" lang="fr">', $html);
        self::assertStringContainsString('<h1>Glossaire</h1>', $html);
        self::assertStringContainsString('<dt id="isbn">', $html);
        self::assertStringContainsString('<dfn><abbr title="International Standard Book Number">ISBN</abbr></dfn>', $html);
        self::assertStringContainsString('<span class="glossary-forms">(ISBNs)</span>', $html);
        self::assertStringContainsString('<dd>The thirteen-digit format of the <a class="glossary-term" href="/fr/glossary#isbn"', $html);
        self::assertStringContainsString('<dd>The identifier of a book.</dd>', $html);
        self::assertStringContainsString('<dfn>R&amp;D</dfn>', $html);
        self::assertSame(4, substr_count($html, '<dt '));
    }

    public function testThePageWithoutTitleInAnotherGlossary(): void
    {
        $html = $this->twig($this->extension(), '{{ glossary_page("rules", "fr") }}')->render('page');

        self::assertStringNotContainsString('<h1>', $html);
        self::assertSame(1, substr_count($html, '<dt '));
    }

    public function testTheTextOfAMissingTermIsEscapedAsHtml5Does(): void
    {
        self::assertSame('it&apos;s &quot;x&quot;', $this->extension()->term('missing', 'it\'s "x"'));
    }
}
