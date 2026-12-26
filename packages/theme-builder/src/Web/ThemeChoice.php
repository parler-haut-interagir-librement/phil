<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Web;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;

/**
 * What the form of the preview holds, read from the address: a preview keeps nothing, so it can be shared as a link.
 */
final readonly class ThemeChoice
{
    /**
     * Longer than any colour the theme reads; the rest of a longer text is of no use, even to show it back.
     */
    private const int MAX_LENGTH = 64;

    private const string PROPOSED_ACCENT = '#7a3e9d';

    public function __construct(
        public string $brand,
        public ?string $accent = null,
        public ContrastTarget $target = ContrastTarget::AA,
    ) {
    }

    /**
     * @throws BadRequestException when a field is sent as a list
     */
    public static function fromRequest(Request $request, string $default): self
    {
        $brand = self::text($request, 'brand');
        $accent = self::text($request, 'accent');

        return new self(
            '' === $brand ? $default : $brand,
            // The colour well of a browser always holds a colour: a box says whether the second one counts.
            '' !== $accent && '' !== $request->query->getString('with_accent') ? $accent : null,
            ContrastTarget::tryFrom($request->query->getString('contrast')) ?? ContrastTarget::AA,
        );
    }

    /**
     * The same choice as the parameters of an address.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        $query = ['brand' => $this->brand, 'contrast' => $this->target->value];

        return null === $this->accent ? $query : [...$query, 'with_accent' => '1', 'accent' => $this->accent];
    }

    /**
     * The second colour, or the one the form proposes until the person chooses.
     */
    public function shownAccent(): string
    {
        return $this->accent ?? self::PROPOSED_ACCENT;
    }

    /**
     * What the colour wells show, which take `#rrggbb` only.
     *
     * @return array{brand: string, accent: string}
     */
    public function wells(): array
    {
        return ['brand' => $this->well($this->brand), 'accent' => $this->well($this->shownAccent())];
    }

    private function well(string $color): string
    {
        // Rounded to the digits of the theme and back, one channel may be one step away: the well would drift at each
        // submission.
        if (1 === preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
            return strtolower($color);
        }

        try {
            return ColorInput::toHex(ColorInput::parse($color));
        } catch (InvalidColorInput) {
            return '#000000';
        }
    }

    /**
     * @throws BadRequestException
     */
    private static function text(Request $request, string $field): string
    {
        return mb_substr(trim(mb_scrub($request->query->getString($field), 'UTF-8')), 0, self::MAX_LENGTH, 'UTF-8');
    }
}
