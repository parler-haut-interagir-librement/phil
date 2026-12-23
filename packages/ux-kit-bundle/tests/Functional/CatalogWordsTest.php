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
        yield 'Image' => [
            '<twig:Image src="/a.jpg" alt="x" :width="4" :height="3" description="y" />',
            ['<summary>Description</summary>'],
            ['<summary>Description</summary>'],
        ];
        yield 'Picture, how it was made' => [
            '<twig:Picture src="/a.jpg" alt="x" :width="4" :height="3" creation="trainedAlgorithmicMedia" />',
            ['>Created using Generative AI</small>'],
            ['>Créé à l’aide de l’IA générative</small>'],
        ];
        yield 'Lightbox' => [
            '<twig:Lightbox id="l" src="/a.jpg" alt="x" :width="4" :height="3" description="y" />',
            ['<summary>Description</summary>', '<span class="isVisuallyHidden">Close</span>'],
            ['<summary>Description</summary>', '<span class="isVisuallyHidden">Fermer</span>'],
        ];
        yield 'Gallery, its lightboxes' => [
            '<twig:Gallery label="g" :lightbox="true" :images="[{src: \'/a.jpg\', alt: \'x\', width: 4, height: 3, description: \'y\'}]" />',
            ['<summary>Description</summary>', '<span class="isVisuallyHidden">Close</span>'],
            ['<summary>Description</summary>', '<span class="isVisuallyHidden">Fermer</span>'],
        ];
        yield 'Gallery, a carousel' => [
            '<twig:Gallery label="g" layout="carousel" :images="[{src: \'/a.jpg\', alt: \'x\', width: 4, height: 3}]" />',
            ['data-previous="Previous"', 'data-next="Next"'],
            ['data-previous="Précédente"', 'data-next="Suivante"'],
        ];
        yield 'Video' => [
            '<twig:Video src="/a.webm" :width="4" :height="3" transcript="y" />',
            ['>Download the video</a>', '<summary>Transcript</summary>'],
            ['>Télécharger la vidéo</a>', '<summary>Transcription</summary>'],
        ];
        yield 'Carousel' => [
            '<twig:Carousel :autoplay="4000"><twig:Carousel:Item :index="1" :count="3">x</twig:Carousel:Item><twig:Carousel:Previous /><twig:Carousel:Next /></twig:Carousel>',
            ['aria-roledescription="carousel"', 'aria-label="Carousel"', 'pause-label-value="Pause"', 'play-label-value="Play"', 'slide-label-value="{index} of {count}"', '>Pause</button>', 'aria-roledescription="slide"', 'aria-label="1 of 3"', '>Previous slide</span>', '>Next slide</span>'],
            ['aria-roledescription="carrousel"', 'aria-label="Carrousel"', 'pause-label-value="Pause"', 'play-label-value="Lecture"', 'slide-label-value="{index} sur {count}"', '>Pause</button>', 'aria-roledescription="diapositive"', 'aria-label="1 sur 3"', '>Diapositive précédente</span>', '>Diapositive suivante</span>'],
        ];
        yield 'Carousel, a slide on its own' => [
            '<twig:Carousel:Item :index="1" :count="3">x</twig:Carousel:Item>',
            ['aria-label="1 of 3"'],
            ['aria-label="1 sur 3"'],
        ];
        yield 'ReactionPicker' => [
            '<twig:ReactionPicker label="x" :groups="[]" />',
            ['aria-label="Search reactions by name"', 'placeholder="Search reactions by name"', '>No reaction has this name.</p>', 'results-value="Reactions shown: {count}"'],
            ['aria-label="Chercher une réaction par son nom"', 'placeholder="Chercher une réaction par son nom"', '>Aucune réaction ne porte ce nom.</p>', "results-value=\"Réactions affichées\u{a0}: {count}\""],
        ];
        yield 'Podium' => [
            '<twig:Podium :places="[]" />',
            ['aria-label="Podium"'],
            ['aria-label="Podium"'],
        ];
        yield 'ScratchCard' => [
            '<twig:ScratchCard>x</twig:ScratchCard>',
            ['>Reveal</button>'],
            ['>Dévoiler</button>'],
        ];
        yield 'AnimatedHeadline' => [
            '<twig:AnimatedHeadline :words="[\'a\', \'b\']" :loop="true" />',
            ['pause-label-value="Pause animation"', 'play-label-value="Play animation"', '>Pause animation</button>'],
            ['pause-label-value="Mettre l’animation en pause"', 'play-label-value="Reprendre l’animation"', '>Mettre l’animation en pause</button>'],
        ];
        yield 'Celebration' => [
            '<twig:Celebration :sounds="true" />',
            ['>Sounds</button>'],
            ['>Sons</button>'],
        ];
        yield 'SeasonalDecor' => [
            '<twig:SeasonalDecor decor="snow" :eggs="3" />',
            ['aria-label="Hide the decorations"', 'egg-label-value="A hidden egg"', 'aria-label="A hidden egg"', 'counter-value="Eggs found: %found% of %total%"', 'hunted-value="Every egg found!"', 'code-message-value="You found the secret code!"'],
            ['aria-label="Masquer les décorations"', 'egg-label-value="Un œuf caché"', 'aria-label="Un œuf caché"', "counter-value=\"Œufs trouvés\u{a0}: %found% sur %total%\"", 'hunted-value="Tous les œufs sont trouvés!"', 'code-message-value="Vous avez trouvé le code secret!"'],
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
        yield 'Image' => ['<twig:Image src="/a.jpg" alt="x" :width="4" :height="3" description="y" descriptionLabel="<b>" creation="print" creationLabel="<i>" />', ['<summary>&lt;b&gt;</summary>', '>&lt;i&gt;</small>']];
        yield 'Picture' => ['<twig:Picture src="/a.jpg" alt="x" :width="4" :height="3" description="y" descriptionLabel="<b>" />', ['<summary>&lt;b&gt;</summary>']];
        yield 'Lightbox' => ['<twig:Lightbox id="l" src="/a.jpg" alt="x" :width="4" :height="3" description="y" descriptionLabel="<b>" closeLabel="<i>" />', ['<summary>&lt;b&gt;</summary>', '>&lt;i&gt;</span>']];
        yield 'Gallery, its lightboxes' => ['<twig:Gallery label="g" :lightbox="true" descriptionLabel="<b>" closeLabel="<i>" :images="[{src: \'/a.jpg\', alt: \'x\', width: 4, height: 3, description: \'y\'}]" />', ['<summary>&lt;b&gt;</summary>', '>&lt;i&gt;</span>']];
        yield 'Gallery, a carousel' => ['<twig:Gallery label="g" layout="carousel" previousLabel="<b>" nextLabel="<i>" :images="[{src: \'/a.jpg\', alt: \'x\', width: 4, height: 3}]" />', ['data-previous="&lt;b&gt;"', 'data-next="&lt;i&gt;"']];
        yield 'Video' => ['<twig:Video src="/a.webm" :width="4" :height="3" transcript="y" fallbackLabel="<b>" transcriptLabel="<i>" />', ['>&lt;b&gt;</a>', '<summary>&lt;i&gt;</summary>']];
        yield 'Carousel' => ['<twig:Carousel :autoplay="4000" roleDescription="<b>" label="<i>" pauseLabel="<u>" playLabel="<s>" slideLabel="{index}/{count}"><twig:Carousel:Item roleDescription="<b>" :index="1" :count="3">x</twig:Carousel:Item><twig:Carousel:Previous text="<b>" /><twig:Carousel:Next text="<i>" /></twig:Carousel>', ['aria-roledescription="&lt;b&gt;" data-slot="carousel"', 'aria-label="&lt;i&gt;"', 'pause-label-value="&lt;u&gt;"', 'play-label-value="&lt;s&gt;"', '>&lt;u&gt;</button>', 'slide-label-value="{index}/{count}"', 'aria-roledescription="&lt;b&gt;" data-slot="carousel-item"', 'aria-label="1/3"', '>&lt;b&gt;</span>', '>&lt;i&gt;</span>']];
        yield 'ReactionPicker' => ['<twig:ReactionPicker label="x" :groups="[]" searchLabel="<b>" emptyLabel="<i>" resultsLabel="{count} <u>" />', ['aria-label="&lt;b&gt;"', 'placeholder="&lt;b&gt;"', '>&lt;i&gt;</p>', 'results-value="{count} &lt;u&gt;"']];
        yield 'Podium' => ['<twig:Podium label="<b>" />', ['aria-label="&lt;b&gt;"']];
        yield 'ScratchCard' => ['<twig:ScratchCard label="<b>">x</twig:ScratchCard>', ['>&lt;b&gt;</button>']];
        yield 'AnimatedHeadline' => ['<twig:AnimatedHeadline :words="[\'a\', \'b\']" :loop="true" pauseLabel="<b>" playLabel="<i>" />', ['pause-label-value="&lt;b&gt;"', 'play-label-value="&lt;i&gt;"', '>&lt;b&gt;</button>']];
        yield 'Celebration' => ['<twig:Celebration :sounds="true" soundLabel="<b>" />', ['>&lt;b&gt;</button>']];
        yield 'SeasonalDecor' => ['<twig:SeasonalDecor decor="snow" :eggs="3" closeLabel="<b>" eggLabel="<i>" counter="%found%/%total%" hunted="<u>" codeMessage="<s>" />', ['aria-label="&lt;b&gt;"', 'egg-label-value="&lt;i&gt;"', 'aria-label="&lt;i&gt;"', 'counter-value="%found%/%total%"', 'hunted-value="&lt;u&gt;"', 'code-message-value="&lt;s&gt;"']];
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

    public function testEveryWayAnImageIsMadeIsSaidInTheLanguageOfThePage(): void
    {
        $this->assertTheWaysAnImageIsMadeAreSaidIn('en');
        $this->speakFrench();
        $this->assertTheWaysAnImageIsMadeAreSaidIn('fr');
    }

    private function assertTheWaysAnImageIsMadeAreSaidIn(string $locale): void
    {
        $catalog = require __DIR__.'/../../translations/phil_ux_kit+intl-icu.'.$locale.'.php';
        self::assertIsArray($catalog);
        $said = 0;

        foreach ($catalog as $key => $words) {
            self::assertIsString($key);
            self::assertIsString($words);

            if (!str_starts_with($key, 'image.creation.')) {
                continue;
            }

            $code = substr($key, \strlen('image.creation.'));
            $html = $this->render('<twig:Image src="/a.jpg" alt="x" :width="4" :height="3" :creation="creation" />', ['creation' => $code]);
            self::assertStringContainsString('data-digital-source-type="'.$code.'">'.$words.'</small>', $html);
            ++$said;
        }

        // The seventeen codes of the IPTC vocabulary and the three it has retired.
        self::assertSame(20, $said);
    }

    private function speakFrench(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('fr');
    }
}
