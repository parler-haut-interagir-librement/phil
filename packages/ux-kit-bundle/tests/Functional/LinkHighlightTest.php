<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * `Link` and `Highlight`, and the filters of numbers through Twig: escaping, and the words of the catalogs.
 */
#[CoversNothing]
final class LinkHighlightTest extends KitTestCase
{
    public function testALinkInASentenceWritesNoClass(): void
    {
        self::assertSame('<a href="/a?b=1&amp;c=2">Read</a>', $this->render('<twig:Link href="/a?b=1&c=2">Read</twig:Link>'));
    }

    public function testALinkAloneAndItsAttributes(): void
    {
        self::assertSame('<a href="/" class="isStandalone mine" hreflang="fr">Home</a>', $this->render('<twig:Link href="/" :isInline="false" class="mine" hreflang="fr">Home</twig:Link>'));
    }

    public function testAnExternalLinkSaysItOpensAWindow(): void
    {
        self::assertSame(
            '<a href="https://example.org" target="_blank" rel="external noopener">Site<span class="isVisuallyHidden"> (opens in a new window)</span></a>',
            $this->render('<twig:Link href="https://example.org" isExternal>Site</twig:Link>'),
        );
    }

    public function testAWantedPageIsSaidInTheLanguageOfThePage(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('fr');

        self::assertSame(
            '<a href="/wiki/x" class="isStandalone isWanted">X<span class="isVisuallyHidden"> (page à créer)</span></a>',
            $this->render('<twig:Link href="/wiki/x" isWanted :isInline="false">X</twig:Link>'),
        );
    }

    public function testAHighlightedTextIsEscaped(): void
    {
        self::assertSame('<span id="h">&lt;b&gt;<mark>École</mark>&lt;/b&gt;</span>', $this->render('<twig:Highlight id="h" :text="text" terms="ecole" />', ['text' => '<b>École</b>']));
        self::assertSame('<span><mark>É</mark>col<mark>e</mark></span>', $this->render('<twig:Highlight text="École" terms="e" :isWholeWord="false" />'));
        self::assertSame('', $this->render('<twig:Highlight :text="null" terms="a" />'));
        self::assertSame('', $this->render('<twig:Highlight text="" terms="a" />'));
    }

    public function testTheFiltersOfNumbers(): void
    {
        self::assertSame(
            '+3 | 1,2'."\u{a0}".'<abbr title="millier">k</abbr> | 3,4'."\u{202f}".'<abbr title="mégaoctets">Mo</abbr> | 12 <span aria-hidden="true">➜</span><span class="isVisuallyHidden">devient</span> 7 (−5)',
            $this->render("{{ 3|signed('fr') }} | {{ 1234|number_compact('fr') }} | {{ 3400000|bytes('fr') }} | {{ 12|value_change(7, 'fr') }}"),
        );
        self::assertStringStartsWith('1', $this->render("{{ 5400|duration_long('fr') }}"));
    }
}
