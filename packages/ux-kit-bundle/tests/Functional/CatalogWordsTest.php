<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The words the recipes write when the page gives none: those of the phil_ux_kit catalogs, in the language of the page,
 * and those of the page, escaped, once it gives them.
 */
#[CoversNothing]
final class CatalogWordsTest extends KitTestCase
{
    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function recipes(): iterable
    {
        yield 'Dialog' => [
            '<twig:Dialog id="d"><twig:Dialog:Content>x</twig:Dialog:Content></twig:Dialog>',
            ['<span class="isVisuallyHidden">Close</span>'],
            ['<span class="isVisuallyHidden">Fermer</span>'],
        ];
        yield 'Sheet' => [
            '<twig:Sheet id="s"><twig:Sheet:Content>x</twig:Sheet:Content></twig:Sheet>',
            ['<span class="isVisuallyHidden">Close</span>'],
            ['<span class="isVisuallyHidden">Fermer</span>'],
        ];
        yield 'Breadcrumb' => [
            '<twig:Breadcrumb><twig:Breadcrumb:Ellipsis /></twig:Breadcrumb>',
            ['aria-label="Breadcrumb"', '<span class="isVisuallyHidden">More</span>'],
            ['aria-label="Fil d’Ariane"', '<span class="isVisuallyHidden">Autres pages</span>'],
        ];
        yield 'SkipLink' => [
            '<twig:SkipLink />',
            ['>Skip to main content</a>'],
            ['>Aller au contenu principal</a>'],
        ];
        yield 'ThemeSwitcher' => [
            '<twig:ThemeSwitcher />',
            ['>Theme</legend>', '>Light</label>', '>Dark</label>', '>System</label>'],
            ['>Thème</legend>', '>Clair</label>', '>Sombre</label>', '>Système</label>'],
        ];
        yield 'CopyButton' => [
            '<twig:CopyButton text="x" />',
            ['data-copy-button-label-value="Copy"', 'data-copy-button-copied-label-value="Copied"', 'data-copy-button-failed-label-value="Copy failed"', '>Copy</button>'],
            ['data-copy-button-label-value="Copier"', 'data-copy-button-copied-label-value="Copié"', 'data-copy-button-failed-label-value="Échec de la copie"', '>Copier</button>'],
        ];
        yield 'Spinner' => [
            '<twig:Spinner />',
            ['<span class="isVisuallyHidden">Loading</span>'],
            ['<span class="isVisuallyHidden">Chargement</span>'],
        ];
        yield 'AutosaveStatus' => [
            '<twig:AutosaveStatus />',
            ['>Use the newer draft</button>', '>Discard the draft</button>', '>Keep it</button>'],
            ['>Prendre le plus récent</button>', '>Abandonner le brouillon</button>', '>Le garder</button>'],
        ];
        yield 'Tag' => [
            '<twig:Tag label="{Symfony}" :removable="true" />',
            ['aria-label="Remove {Symfony}"'],
            ['aria-label="Retirer {Symfony}"'],
        ];
        yield 'NumberInput' => [
            '<twig:NumberInput name="n" />',
            ['aria-label="Decrease"', 'aria-label="Increase"'],
            ['aria-label="Diminuer"', 'aria-label="Augmenter"'],
        ];
        yield 'FileInput' => [
            '<twig:FileInput name="f" label="x" />',
            ['data-file-input-rejected-label-value="Files left out: {count}"', '>Remove</button>'],
            ["data-file-input-rejected-label-value=\"Fichiers écartés\u{a0}: {count}\"", '>Retirer</button>'],
        ];
        yield 'ColorPicker' => [
            '<twig:ColorPicker label="x" :swatches="[\'#336699\']" />',
            ['aria-label="Hexadecimal value"', 'aria-label="Suggested colours"'],
            ['aria-label="Valeur hexadécimale"', 'aria-label="Couleurs suggérées"'],
        ];
        yield 'DatePicker' => [
            '<twig:DatePicker id="d" />',
            ['aria-label="Choose a date"', 'aria-label="Previous month"', 'aria-label="Next month"'],
            ['aria-label="Choisir une date"', 'aria-label="Mois précédent"', 'aria-label="Mois suivant"'],
        ];
        yield 'DatePicker, a range' => [
            '<twig:DatePicker id="d" :range="true" />',
            ['<span>Start</span>', '<span>End</span>', 'range-start-label-value="start of the range"', 'range-end-label-value="end of the range"', 'aria-label="Choose a date"', 'aria-label="Previous month"', 'aria-label="Next month"'],
            ['<span>Début</span>', '<span>Fin</span>', 'range-start-label-value="début de la période"', 'range-end-label-value="fin de la période"', 'aria-label="Choisir une date"', 'aria-label="Mois précédent"', 'aria-label="Mois suivant"'],
        ];
        yield 'Rating, read-only' => [
            '<twig:Rating label="Note" :value="3.5" />',
            ['aria-label="Note 3.5 of 5"'],
            ['aria-label="Note 3,5 sur 5"'],
        ];
        yield 'Rating, a field' => [
            '<twig:Rating label="Note" name="n" :max="2" />',
            ['>1 of 2</span>', '>2 of 2</span>'],
            ['>1 sur 2</span>', '>2 sur 2</span>'],
        ];
    }

    /**
     * @param list<string> $english
     * @param list<string> $french
     */
    #[DataProvider('recipes')]
    public function testTheWordsAreThoseOfTheCatalogInTheLanguageOfThePage(string $template, array $english, array $french): void
    {
        $html = $this->render($template);

        foreach ($english as $words) {
            self::assertStringContainsString($words, $html);
        }

        $this->speakFrench();
        $html = $this->render($template);

        foreach ($french as $words) {
            self::assertStringContainsString($words, $html);
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function overrides(): iterable
    {
        yield 'Dialog' => ['<twig:Dialog id="d"><twig:Dialog:Content closeLabel="<b>">x</twig:Dialog:Content></twig:Dialog>', ['>&lt;b&gt;</span>']];
        yield 'Sheet' => ['<twig:Sheet id="s"><twig:Sheet:Content closeLabel="<b>">x</twig:Sheet:Content></twig:Sheet>', ['>&lt;b&gt;</span>']];
        yield 'Breadcrumb' => ['<twig:Breadcrumb label="<b>"><twig:Breadcrumb:Ellipsis text="<i>" /></twig:Breadcrumb>', ['aria-label="&lt;b&gt;"', '>&lt;i&gt;</span>']];
        yield 'SkipLink' => ['<twig:SkipLink text="<b>" />', ['>&lt;b&gt;</a>']];
        yield 'ThemeSwitcher' => ['<twig:ThemeSwitcher label="<b>" lightLabel="<i>" darkLabel="<u>" systemLabel="<s>" />', ['>&lt;b&gt;</legend>', '>&lt;i&gt;</label>', '>&lt;u&gt;</label>', '>&lt;s&gt;</label>']];
        yield 'CopyButton' => ['<twig:CopyButton label="<b>" copiedLabel="<i>" failedLabel="<u>" />', ['>&lt;b&gt;</button>', 'button-label-value="&lt;b&gt;"', 'copied-label-value="&lt;i&gt;"', 'failed-label-value="&lt;u&gt;"']];
        yield 'Spinner' => ['<twig:Spinner label="<b>" />', ['>&lt;b&gt;</span>']];
        yield 'Tag' => ['<twig:Tag label="<b>" :removable="true" removeLabel="Drop {label}" />', ['aria-label="Drop &lt;b&gt;"']];
        yield 'NumberInput' => ['<twig:NumberInput decrementLabel="<b>" incrementLabel="<i>" />', ['aria-label="&lt;b&gt;"', 'aria-label="&lt;i&gt;"']];
        yield 'FileInput' => ['<twig:FileInput name="f" label="x" rejectedLabel="{count} <b>" clearLabel="<i>" />', ['rejected-label-value="{count} &lt;b&gt;"', '>&lt;i&gt;</button>']];
        yield 'ColorPicker' => ['<twig:ColorPicker label="x" :swatches="[\'#336699\']" valueLabel="<b>" swatchesLabel="<i>" />', ['aria-label="&lt;b&gt;"', 'aria-label="&lt;i&gt;"']];
        yield 'DatePicker' => ['<twig:DatePicker openLabel="<b>" previousLabel="<i>" nextLabel="<u>" />', ['aria-label="&lt;b&gt;"', 'aria-label="&lt;i&gt;"', 'aria-label="&lt;u&gt;"']];
        yield 'DatePicker, a range' => ['<twig:DatePicker :range="true" startLabel="<b>" endLabel="<i>" rangeStartLabel="<u>" rangeEndLabel="<s>" />', ['<span>&lt;b&gt;</span>', '<span>&lt;i&gt;</span>', 'range-start-label-value="&lt;u&gt;"', 'range-end-label-value="&lt;s&gt;"']];
        yield 'Rating' => ['<twig:Rating label="Note" :value="2" starLabel="{value}/{max} <b>" />', ['aria-label="Note 2/5 &lt;b&gt;"']];
        yield 'Rating, a field' => ['<twig:Rating label="Note" name="n" :max="1" starLabel="{value}/{max} <b>" />', ['>1/1 &lt;b&gt;</span>']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('overrides')]
    public function testTheWordsOfThePageReplaceThoseOfTheCatalog(string $template, array $expected): void
    {
        $this->speakFrench();
        $html = $this->render($template);

        foreach ($expected as $words) {
            self::assertStringContainsString($words, $html);
        }
    }

    public function testTheEndsOfARangeAreReadInTheLanguageOfItsDates(): void
    {
        $html = $this->render('<twig:DatePicker id="d" :range="true" locale="fr-CA" />');

        self::assertStringContainsString('range-start-label-value="début de la période"', $html);
        self::assertStringContainsString('range-end-label-value="fin de la période"', $html);
        self::assertStringContainsString('aria-label="Choose a date"', $html);
    }

    private function speakFrench(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('fr');
    }
}
