<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use DateTimeImmutable;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;

/**
 * What an Apple Wallet pass says. The pass type and the team come from the `SigningIdentity` that signs it.
 *
 * A pass always has a QR code. Wallet draws the first barcode it can: the QR code is placed first unless `$qrFirst` is
 * false. Colors are given together, a background and a text, or not at all, so that their contrast can be verified.
 */
final readonly class ApplePass
{
    /** @var non-empty-list<Barcode> */
    public array $barcodes;

    /**
     * @param string                  $serialNumber       letters, digits and hyphens; a UUID, never an order number: the
     *                                                    phone's requests show it
     * @param LocalizedText           $description        what VoiceOver says of the pass
     * @param non-empty-list<Barcode> $barcodes
     * @param bool                    $sharingProhibited  removes the share button, which prevents no copy
     * @param string|null             $groupingIdentifier groups the tickets of one event; event tickets only
     *
     * @throws PassRefused when Wallet would not open the pass, or its text would be hard to read
     */
    public function __construct(
        public PassStyle $style,
        public string $serialNumber,
        public string $organizationName,
        public LocalizedText $description,
        array $barcodes,
        public Fields $fields,
        public Artwork $artwork,
        public ?DateTimeImmutable $relevantFrom = null,
        public ?DateTimeImmutable $relevantUntil = null,
        public ?DateTimeImmutable $expiresAt = null,
        public bool $voided = false,
        public bool $sharingProhibited = true,
        public ?string $groupingIdentifier = null,
        public ?UpdateAddress $updates = null,
        public ?LocalizedText $logoText = null,
        public ?Color $background = null,
        public ?Color $foreground = null,
        public ?Color $label = null,
        bool $qrFirst = true,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9-]{1,64}$/D', $serialNumber)) {
            throw PassRefused::because('The serial number of a pass has 1 to 64 letters, digits or hyphens.');
        }

        Text::line($organizationName, 'The name of the organization');

        if (!array_any($barcodes, self::isQr(...))) {
            throw PassRefused::because('A pass has a QR code, whatever other barcode it has.');
        }

        if ($qrFirst) {
            // The sort is stable: the other barcodes keep their order.
            usort($barcodes, static fn (Barcode $one, Barcode $other): int => self::isQr($other) <=> self::isQr($one));
        }

        $this->barcodes = $barcodes;

        // Compared in whole seconds, as they are written.
        if ($relevantUntil instanceof DateTimeImmutable && (!$relevantFrom instanceof DateTimeImmutable || $relevantUntil->getTimestamp() <= $relevantFrom->getTimestamp())) {
            throw PassRefused::because('A pass stops being relevant after it starts to be.');
        }

        if (null !== $groupingIdentifier) {
            if (PassStyle::EventTicket !== $style) {
                throw PassRefused::because('Only event tickets are grouped.');
            }

            Text::line($groupingIdentifier, 'The grouping identifier');
        }

        $this->checkImages();
        $this->checkColors();
    }

    private static function isQr(Barcode $barcode): bool
    {
        return BarcodeFormat::Qr === $barcode->format;
    }

    private function checkImages(): void
    {
        $kinds = $this->artwork->kinds();
        $refused = array_diff($kinds, ['icon', 'logo'], $this->style->images());

        if ([] !== $refused) {
            throw PassRefused::because(\sprintf('A pass of the style "%s" does not show this image: %s.', $this->style->value, implode(', ', $refused)));
        }

        if (\in_array('strip', $kinds, true) && [] !== array_intersect(['background', 'thumbnail'], $kinds)) {
            throw PassRefused::because('A ticket has a strip, or a background and a thumbnail, not both.');
        }
    }

    private function checkColors(): void
    {
        if (!$this->background instanceof Color && !$this->foreground instanceof Color && !$this->label instanceof Color) {
            return;
        }

        if (!$this->background instanceof Color || !$this->foreground instanceof Color) {
            throw PassRefused::because('The background and the text of a pass get their colors together.');
        }

        foreach (array_filter([$this->foreground, $this->label]) as $text) {
            if ($text->contrastWith($this->background) < Color::MIN_CONTRAST) {
                throw PassRefused::because(\sprintf('The color %s is hard to read on %s: a contrast of %.1f is needed.', $text->toHex(), $this->background->toHex(), Color::MIN_CONTRAST));
            }
        }
    }
}
