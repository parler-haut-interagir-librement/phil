<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Format;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * @internal the CSS of a value of the format. Every number is written again from its value and every name checked, so
 *           that nothing of a file reaches the stylesheet as it was typed.
 */
final readonly class DtcgValue
{
    private const array GENERIC_FAMILIES = [
        'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-serif', 'ui-sans-serif', 'ui-monospace',
        'ui-rounded', 'math', 'emoji', '-apple-system',
    ];

    private const int MAX_ITEMS = 32;

    private const float LARGEST = 1000000.0;

    public function __construct(private TokenSheet $sheet)
    {
    }

    /**
     * @throws InvalidColor when a token sheet holds a malformed OKLCH colour
     */
    public function css(?string $type, mixed $value, string $property): string|SkipReason
    {
        if (\is_string($value) && str_starts_with($value, '{')) {
            return $this->alias($value, $property);
        }

        return match ($type) {
            'color' => $this->color($value, $this->mayBeTranslucent($property)),
            'dimension' => $this->quantity($value, ['px', 'rem']),
            'duration' => $this->quantity($value, ['ms', 's']),
            'number' => $this->number($value) ?? SkipReason::Unsupported,
            'fontWeight' => $this->fontWeight($value),
            'fontFamily' => $this->fontFamily($value),
            'cubicBezier' => $this->cubicBezier($value),
            'shadow' => $this->shadow($value),
            default => SkipReason::Unsupported,
        };
    }

    /**
     * @param string|null $property the property that takes the alias; null inside a shadow, where a colour may be
     *                              translucent
     *
     * @throws InvalidColor
     */
    private function alias(string $value, ?string $property): string|SkipReason
    {
        if (1 !== preg_match('/^\{([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)(?:\.\$root)?\}$/D', $value, $match)) {
            return SkipReason::Unsupported;
        }

        $target = '--phil-'.str_replace('.', '-', $match[1]);

        if (!DtcgFormat::declares($this->sheet, $target)) {
            return SkipReason::Unknown;
        }

        // The contrast rule reads no opacity: a translucent colour is refused by its name as by its value.
        if (null !== $property && $this->mayBeTranslucent($target) && !$this->mayBeTranslucent($property)) {
            return SkipReason::Translucent;
        }

        return 'var('.$target.')';
    }

    private function color(mixed $value, bool $mayBeTranslucent): string|SkipReason
    {
        if (\is_string($value)) {
            return $this->typed($value);
        }

        $components = \is_array($value) ? $value['components'] ?? null : null;

        if (!\is_array($value) || !\is_array($components) || 3 !== \count($components)) {
            return SkipReason::Unsupported;
        }

        // `none` is a component that is missing, 0 once shown.
        $numbers = array_map(static fn (mixed $component): ?float => 'none' === $component ? 0.0 : self::float($component), array_values($components));
        $alpha = self::float($value['alpha'] ?? 1);

        if (null === $numbers[0] || null === $numbers[1] || null === $numbers[2] || null === $alpha || $alpha < 0 || $alpha > 1) {
            return SkipReason::Unsupported;
        }

        if ($alpha < 1.0 && !$mayBeTranslucent) {
            return SkipReason::Translucent;
        }

        $css = match ($value['colorSpace'] ?? null) {
            'oklch' => $this->typed(\sprintf('oklch(%.6F %.6F %.4F)', $numbers[0], $numbers[1], $numbers[2])),
            'srgb' => min($numbers) < 0.0 || max($numbers) > 1.0
                ? SkipReason::OutsideSrgb
                : ColorInput::format(ColorInput::fromSrgb($numbers[0], $numbers[1], $numbers[2])),
            default => SkipReason::Unsupported,
        };

        return \is_string($css) && $alpha < 1.0 ? \sprintf('%s / %.4F)', substr($css, 0, -1), $alpha) : $css;
    }

    private function typed(string $value): string|SkipReason
    {
        try {
            return ColorInput::format(ColorInput::parse($value));
        } catch (InvalidColorInput $invalidColorInput) {
            return SkipReason::of($invalidColorInput->problem);
        }
    }

    /**
     * Only where the sheets have a translucent colour themselves, as for a shadow or a backdrop.
     *
     * @throws InvalidColor
     */
    private function mayBeTranslucent(string $property): bool
    {
        return array_any(Scheme::cases(), function (Scheme $scheme) use ($property): bool {
            $color = $this->sheet->resolve($property, $scheme);

            return $color instanceof Oklch && $color->alpha < 1.0;
        });
    }

    /**
     * @param list<string> $units
     */
    private function quantity(mixed $value, array $units): string|SkipReason
    {
        $number = \is_array($value) ? $this->number($value['value'] ?? null) : null;
        $unit = \is_array($value) ? $value['unit'] ?? null : null;

        return null === $number || !\is_string($unit) || !\in_array($unit, $units, true) ? SkipReason::Unsupported : $number.$unit;
    }

    private function fontWeight(mixed $value): string|SkipReason
    {
        return \is_int($value) && $value >= 1 && $value <= 1000 ? (string) $value : SkipReason::Unsupported;
    }

    private function fontFamily(mixed $value): string|SkipReason
    {
        $families = \is_array($value) ? $value : [$value];

        if ([] === $families || \count($families) > self::MAX_ITEMS) {
            return SkipReason::Unsupported;
        }

        $css = [];

        foreach ($families as $family) {
            if (!\is_string($family) || 1 !== preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,79}$|^-apple-system$/Du', $family)) {
                return SkipReason::Unsupported;
            }

            $css[] = \in_array($family, self::GENERIC_FAMILIES, true) ? $family : '"'.$family.'"';
        }

        return implode(', ', $css);
    }

    private function cubicBezier(mixed $value): string|SkipReason
    {
        $points = \is_array($value) && array_is_list($value) ? array_map($this->number(...), $value) : [];

        if (4 !== \count($points) || \in_array(null, $points, true) || $points[0] < 0 || $points[0] > 1 || $points[2] < 0 || $points[2] > 1) {
            return SkipReason::Unsupported;
        }

        return 'cubic-bezier('.implode(', ', $points).')';
    }

    /**
     * @throws InvalidColor
     */
    private function shadow(mixed $value): string|SkipReason
    {
        $layers = \is_array($value) && array_is_list($value) ? $value : [$value];

        if ([] === $layers || \count($layers) > self::MAX_ITEMS) {
            return SkipReason::Unsupported;
        }

        $css = [];

        foreach ($layers as $layer) {
            $layer = \is_array($layer) ? $layer : [];
            $parts = [];

            foreach (['offsetX', 'offsetY', 'blur', 'spread'] as $length) {
                $part = $this->quantity($layer[$length] ?? ['value' => 0, 'unit' => 'px'], ['px', 'rem']);

                if ($part instanceof SkipReason) {
                    return $part;
                }

                $parts[] = $part;
            }

            $color = $layer['color'] ?? null;
            $color = \is_string($color) && str_starts_with($color, '{') ? $this->alias($color, null) : $this->color($color, true);

            if ($color instanceof SkipReason) {
                return $color;
            }

            $css[] = (true === ($layer['inset'] ?? false) ? 'inset ' : '').implode(' ', $parts).' '.$color;
        }

        return implode(', ', $css);
    }

    /**
     * A number without an exponent nor a trailing zero; null for anything else, or one no style needs.
     */
    private function number(mixed $value): ?string
    {
        $number = self::float($value);

        if (null === $number || abs($number) > self::LARGEST) {
            return null;
        }

        $css = rtrim(rtrim(\sprintf('%.6F', $number), '0'), '.');

        return '-0' === $css ? '0' : $css;
    }

    private static function float(mixed $value): ?float
    {
        return \is_int($value) || \is_float($value) ? $value : null;
    }
}
