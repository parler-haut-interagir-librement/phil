<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * The HTML of a shoppable image, readable without JavaScript and without CSS.
 *
 * Each hotspot is a button named by its product that opens the product's card, a native popover (`popovertarget`),
 * so the keyboard and screen readers reach it with no script. The list of the products under the image is the
 * fallback where the popover is not supported, and what a screen reader reads in order.
 *
 * The position of a hotspot is written in data attributes, never in a `style` attribute, so a strict
 * Content-Security-Policy holds. The `hotspots` Stimulus controller of the package places the buttons on the image and
 * each card beside its hotspot; without it, the buttons stay under the image, their names shown.
 */
final readonly class ShoppableImageRenderer
{
    private const string CONTROLLER = 'phil--shoppable-images--hotspots';

    private ShoppableImageLabels $labels;

    /**
     * @param ShoppableImageLabels|null $labels the words of the page's language, English by default
     */
    public function __construct(
        private ProductCards $cards,
        ?ShoppableImageLabels $labels = null,
    ) {
        $this->labels = $labels ?? ShoppableImageLabels::english();
    }

    /**
     * @param string                    $id     unique in the page; the ids of the cards and of the list are it, a dash, then more
     * @param ShoppableImageLabels|null $labels the words of this image, when its language is not the renderer's
     *
     * @throws InvalidShoppableImage with an id that is not a letter followed by letters, digits, `-` or `_`
     */
    public function render(ShoppableImage $image, string $id, ?ShoppableImageLabels $labels = null): string
    {
        Html::checkId($id);

        $labels ??= $this->labels;
        $cards = $this->cards->cards($image->skus());
        $html = [
            '<figure class="shoppable-image" id="'.$id.'" data-controller="'.self::CONTROLLER.'">',
            '<div class="shoppable-image__frame">',
            \sprintf('<img src="%s" alt="%s" width="%d" height="%d">', Html::escape($image->source), Html::escape($image->alternative), $image->width, $image->height),
        ];

        $number = 0;
        foreach ($image->hotspots as $hotspot) {
            $card = $cards[$hotspot->sku] ?? null;
            if (null === $card) {
                continue;
            }
            $cardId = $id.'-'.++$number;
            $html[] = \sprintf(
                '<button type="button" class="shoppable-image__hotspot" data-%s-target="point" data-x="%s" data-y="%s" popovertarget="%s"><span class="shoppable-image__label">%s</span></button>',
                self::CONTROLLER,
                $hotspot->position->left(),
                $hotspot->position->top(),
                $cardId,
                Html::escape($card->name),
            );
            $html[] = \sprintf(
                '<div class="shoppable-image__card" id="%s" popover role="dialog" aria-labelledby="%1$s-name" data-action="beforetoggle->%s#toggle">%s</div>',
                $cardId,
                self::CONTROLLER,
                $this->product($card, $cardId, $labels),
            );
        }
        $html[] = '</div>';

        if ($number > 0) {
            $html[] = '<ul class="shoppable-image__products" aria-label="'.Html::escape($labels->products).'">';
            $line = 0;
            foreach ($image->skus() as $sku) {
                if (isset($cards[$sku])) {
                    $html[] = '<li>'.$this->product($cards[$sku], $id.'-product-'.++$line, $labels).'</li>';
                }
            }
            $html[] = '</ul>';
        }
        $html[] = '</figure>';

        return implode("\n", $html);
    }

    private function product(ProductCard $card, string $id, ShoppableImageLabels $labels): string
    {
        $html = '<a id="'.$id.'-name" href="'.Html::escape($card->url).'">'.Html::escape($card->name).'</a>';
        if (null !== $card->price) {
            $html .= ' <span class="shoppable-image__price">'.Html::escape($card->price).'</span>';
        }
        if (!$card->addToCart instanceof AddToCart) {
            return $html;
        }

        $html .= ' <form class="shoppable-image__add" method="post" action="'.Html::escape($card->addToCart->action).'">';
        foreach ($card->addToCart->fields as $name => $value) {
            $html .= '<input type="hidden" name="'.Html::escape((string) $name).'" value="'.Html::escape($value).'">';
        }

        return $html.\sprintf('<button type="submit" id="%s-add" aria-labelledby="%1$s-add %1$s-name">%s</button></form>', $id, Html::escape($labels->addToCart));
    }
}
