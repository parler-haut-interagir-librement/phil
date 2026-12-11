<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\QrCode\Content\Url;
use Phil\QrCode\ErrorCorrection;
use Phil\QrCode\QrCode;
use Phil\QrCode\SvgWriter;
use Phil\QrMenu\Exception\InvalidMenu;

/**
 * The code of a spot, drawn by `phil/qr-code`, and the card printed for its table: the code, the spot's name, and the
 * short address written out in full, so that a guest without a camera, or whose reader fails, types it instead.
 */
final readonly class MenuQr
{
    /**
     * @param ErrorCorrection $level Quartile by default: a card on a table gets stained and scratched
     */
    public function __construct(
        private SvgWriter $writer = new SvgWriter(),
        private ErrorCorrection $level = ErrorCorrection::Quartile,
    ) {
    }

    /**
     * The code of an address as an SVG image, named by the address for screen readers.
     */
    public function svg(string $url): string
    {
        return $this->writer->write(QrCode::encode(new Url($url), $this->level));
    }

    /**
     * The card of a spot as an HTML `<figure>`: the code, then a caption with the spot's label, the words that say
     * what to do, and the address as a link, without its scheme.
     *
     * @param string       $base    the base address of the menu, as `Spot::url()` takes it
     * @param Wording|null $wording the words of the card; English when null
     *
     * @throws InvalidMenu when the base address is not absolute, with an ASCII host
     */
    public function card(Spot $spot, string $base, ?Wording $wording = null): string
    {
        $url = $spot->url($base);
        $shown = explode('://', $url, 2)[1];

        return '<figure class="qr-menu-card">'.$this->svg($url).'<figcaption>'
            .'<span class="qr-menu-card-spot">'.$this->escape($spot->label).'</span> '
            .'<span class="qr-menu-card-hint">'.$this->escape(($wording ?? Wording::english())->scanToRead).'</span> '
            .'<a class="qr-menu-card-url" href="'.$this->escape($url).'">'.$this->escape($shown).'</a>'
            .'</figcaption></figure>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
