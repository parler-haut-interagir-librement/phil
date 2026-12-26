<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\ShoppableImage;

/**
 * The words of the hotspot editor, in the language of the administration.
 */
final readonly class EditorLabels
{
    private const string NO_BREAK = "\u{00A0}";

    /**
     * @param string                $hotspot  the name of a row and of its marker, with `{number}`
     * @param string                $added    said when a hotspot is added, with `{number}`
     * @param string                $moved    said when a hotspot changes places in the reading order, with `{number}`
     * @param array<string, string> $problems the message of each problem, by the value of its `HotspotProblem`, with
     *                                        `{max}` for the most hotspots an image may have
     *
     * @throws InvalidShoppableImage with an empty text, a text without its `{number}`, or without a message for each problem
     */
    public function __construct(
        public string $hotspots,
        public string $hint,
        public string $hotspot,
        public string $sku,
        public string $left,
        public string $top,
        public string $remove,
        public string $earlier,
        public string $later,
        public string $add,
        public string $added,
        public string $moved,
        public array $problems,
    ) {
        foreach ([$hotspots, $hint, $sku, $left, $top, $remove, $earlier, $later, $add] as $text) {
            if ('' === trim($text)) {
                throw InvalidShoppableImage::because('Each text of the editor names a field or a button: none is empty.');
            }
        }
        foreach ([$hotspot, $added, $moved] as $text) {
            if (!str_contains($text, '{number}')) {
                throw InvalidShoppableImage::because(\sprintf('The editor names a hotspot by its {number}; got "%s".', $text));
            }
        }
        foreach (HotspotProblem::cases() as $problem) {
            if ('' === trim($problems[$problem->value] ?? '')) {
                throw InvalidShoppableImage::because(\sprintf('The editor has a message for the problem "%s".', $problem->value));
            }
        }
    }

    public static function english(): self
    {
        return new self(
            'Hotspots',
            'Choose a place on the image, or add a hotspot and type its position. Drag a marker, or move it with the arrow keys. The order of the hotspots is their reading order.',
            'Hotspot {number}',
            'Product SKU',
            'From the left (%)',
            'From the top (%)',
            'Remove this hotspot',
            'Move earlier',
            'Move later',
            'Add a hotspot',
            'Hotspot {number} added.',
            'Moved: it is now hotspot {number}.',
            [
                HotspotProblem::Sku->value => 'Enter the SKU of a product, at most 64 characters.',
                HotspotProblem::Left->value => 'Enter a number from 0 to 100, with at most two decimals.',
                HotspotProblem::Top->value => 'Enter a number from 0 to 100, with at most two decimals.',
                HotspotProblem::TooMany->value => 'An image has at most {max} hotspots: remove some.',
                HotspotProblem::Malformed->value => 'The hotspots could not be read, and nothing was changed. Try again.',
            ],
        );
    }

    public static function french(): self
    {
        return new self(
            'Points chauds',
            'Choisissez un endroit sur l’image, ou ajoutez un point et entrez sa position. Glissez un repère, ou déplacez-le avec les flèches du clavier. L’ordre des points est leur ordre de lecture.',
            'Point {number}',
            'SKU du produit',
            'Depuis la gauche (%)',
            'Depuis le haut (%)',
            'Retirer ce point',
            'Déplacer avant',
            'Déplacer après',
            'Ajouter un point',
            'Point {number} ajouté.',
            'Déplacé'.self::NO_BREAK.': c’est maintenant le point {number}.',
            [
                HotspotProblem::Sku->value => 'Entrez le SKU d’un produit, d’au plus 64 caractères.',
                HotspotProblem::Left->value => 'Entrez un nombre de 0 à 100, avec au plus deux décimales.',
                HotspotProblem::Top->value => 'Entrez un nombre de 0 à 100, avec au plus deux décimales.',
                HotspotProblem::TooMany->value => 'Une image a au plus {max} points'.self::NO_BREAK.': retirez-en.',
                HotspotProblem::Malformed->value => 'Les points n’ont pas pu être lus, et rien n’a été changé. Réessayez.',
            ],
        );
    }

    public function hotspot(int $number): string
    {
        return str_replace('{number}', (string) $number, $this->hotspot);
    }

    public function problem(HotspotProblem $problem): string
    {
        return str_replace('{max}', (string) ShoppableImage::MAX_HOTSPOTS, $this->problems[$problem->value]);
    }
}
