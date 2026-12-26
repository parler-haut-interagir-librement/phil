<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Format;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\ThemeBuilder\Exception\UnreadableThemeFile;
use Phil\ThemeBuilder\Internal\Gamut;
use Phil\ThemeBuilder\Theme;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Calc;
use Phil\UxCss\Token\Quantity;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * A theme as the variables of shadcn/ui: `:root` for the light scheme and `.dark` for the dark one, in OKLCH.
 *
 * shadcn names what a colour is for in its own components, phil-ux the role it plays: writing gives each variable the
 * nearest token, reading takes those that name one token and no other. The variables of the charts and of the sidebar
 * are written only.
 */
final readonly class ShadcnFormat
{
    /** The largest stylesheet read, in bytes. */
    public const int MAX_BYTES = 131072;

    /** The variables read and written, by the token after `--phil-color-`. */
    private const array PAIRS = [
        'background' => 'surface',
        'foreground' => 'text',
        'card' => 'surface-raised',
        'primary' => 'brand-fill-loud',
        'primary-foreground' => 'brand-on-loud',
        'secondary' => 'neutral-fill-quiet',
        'secondary-foreground' => 'neutral-on-quiet',
        'muted-foreground' => 'text-muted',
        'accent' => 'brand-fill-quiet',
        'accent-foreground' => 'brand-on-quiet',
        'destructive' => 'danger-fill-loud',
        'destructive-foreground' => 'danger-on-loud',
        'border' => 'border',
        'ring' => 'focus',
    ];

    /** The variables written only, each of them a second name of a token. */
    private const array WRITTEN = [
        'card-foreground' => 'text',
        'popover' => 'surface-raised',
        'popover-foreground' => 'text',
        'muted' => 'surface-raised',
        'input' => 'neutral-border-loud',
        'chart-1' => 'brand-fill-loud',
        'chart-2' => 'info-fill-loud',
        'chart-3' => 'success-fill-loud',
        'chart-4' => 'warning-fill-loud',
        'chart-5' => 'danger-fill-loud',
        'sidebar' => 'surface-raised',
        'sidebar-foreground' => 'text',
        'sidebar-primary' => 'brand-fill-loud',
        'sidebar-primary-foreground' => 'brand-on-loud',
        'sidebar-accent' => 'brand-fill-quiet',
        'sidebar-accent-foreground' => 'brand-on-quiet',
        'sidebar-border' => 'border',
        'sidebar-ring' => 'focus',
    ];

    public function __construct(private ThemeBuilder $builder)
    {
    }

    /**
     * @throws InvalidColor
     */
    public function write(Theme $theme): string
    {
        $css = '';

        foreach ([':root' => Scheme::Light, '.dark' => Scheme::Dark] as $selector => $scheme) {
            $radius = Scheme::Light === $scheme ? $this->radius($theme->sheet) : null;
            $lines = null === $radius ? '' : \sprintf("    --radius: %s;\n", $radius);

            foreach ([...self::PAIRS, ...self::WRITTEN] as $variable => $token) {
                $color = $theme->sheet->resolve('--phil-color-'.$token, $scheme);

                if ($color instanceof Oklch) {
                    $lines .= \sprintf("    --%s: %s;\n", $variable, ColorInput::format($color));
                }
            }

            $css .= ('' === $css ? '' : "\n").$selector." {\n".$lines."}\n";
        }

        return $css;
    }

    /**
     * The theme of a stylesheet, checked. A translucent colour, as the borders of the dark scheme of shadcn, becomes the
     * opaque one seen over the background.
     *
     * @throws UnreadableThemeFile
     * @throws InvalidColor        when a token sheet of the builder holds a malformed OKLCH colour
     */
    public function read(string $css): ImportedTheme
    {
        if (\strlen($css) > self::MAX_BYTES) {
            throw UnreadableThemeFile::tooLarge(self::MAX_BYTES);
        }

        // A comment left open runs to the end, as in CSS.
        $css = (string) preg_replace('#/\*.*?(?:\*/|\z)#s', '', $css);
        $root = $this->variables($css, ':root');
        $dark = $this->variables($css, '.dark');

        if ([] === $root && [] === $dark) {
            throw UnreadableThemeFile::notShadcn();
        }

        $sheet = $this->builder->sheet();
        $declarations = [];
        $skipped = [];

        foreach (array_keys($root + $dark) as $variable) {
            if ('radius' === $variable) {
                $unit = $this->radiusUnit($root['radius'] ?? $dark['radius']);

                if (null === $unit || !$sheet->has('--phil-radius-unit')) {
                    $skipped['--radius'] = SkipReason::Unsupported;
                } else {
                    $declarations['--phil-radius-unit'] = $unit;
                }

                continue;
            }

            $token = self::PAIRS[$variable] ?? null;

            if (null === $token || !$sheet->has('--phil-color-'.$token)) {
                $skipped['--'.$variable] = SkipReason::Unknown;

                continue;
            }

            // A variable `.dark` does not set keeps the value of `:root` there; one it alone sets says nothing of the
            // light scheme, which keeps that of phil-ux.
            $light = isset($root[$variable]) ? $this->color($root[$variable], $root['background'] ?? null) : $this->ours($sheet, $token, Scheme::Light);
            $night = $this->color($dark[$variable] ?? $root[$variable] ?? '', $dark['background'] ?? $root['background'] ?? null);

            if ($light instanceof SkipReason || $night instanceof SkipReason) {
                $skipped['--'.$variable] = $light instanceof SkipReason ? $light : $night;

                continue;
            }

            $declarations['--phil-color-'.$token] = $light === $night ? $light : \sprintf('light-dark(%s, %s)', $light, $night);
        }

        return new ImportedTheme($this->builder->theme($declarations), $skipped);
    }

    /**
     * The variables every rule of exactly this selector declares, the later winning.
     *
     * @return array<array-key, string>
     */
    private function variables(string $css, string $selector): array
    {
        preg_match_all('/(?<=^|[\s{}])'.preg_quote($selector, '/').'\s*\{([^{}]*)\}/', $css, $rules);
        $variables = [];

        foreach ($rules[1] as $rule) {
            foreach (explode(';', $rule) as $declaration) {
                if (1 === preg_match('/^\s*--([A-Za-z0-9_-]+)\s*:(.*)/s', $declaration, $match)) {
                    $variables[$match[1]] = trim($match[2]);
                }
            }
        }

        return $variables;
    }

    private function color(string $value, ?string $background): string|SkipReason
    {
        try {
            $color = Oklch::fromCss($value);
        } catch (InvalidColor) {
            return $this->opaque($value);
        }

        if ($color->alpha >= 1.0) {
            return $this->opaque($value);
        }

        try {
            $under = null === $background ? null : ColorInput::parse($background);
        } catch (InvalidColorInput) {
            $under = null;
        }

        if (!$under instanceof Oklch || $color->alpha < 0.0) {
            return SkipReason::Translucent;
        }

        $seen = new Oklch($color->lightness, $color->chroma, $color->hue)->over($under, $color->alpha);

        return $this->opaque(ColorInput::format(Gamut::fit($seen->lightness, $seen->chroma, $seen->hue)));
    }

    private function opaque(string $value): string|SkipReason
    {
        try {
            return ColorInput::format(ColorInput::parse($value));
        } catch (InvalidColorInput $invalidColorInput) {
            return SkipReason::of($invalidColorInput->problem);
        }
    }

    /**
     * @throws InvalidColor
     */
    private function ours(TokenSheet $sheet, string $token, Scheme $scheme): string|SkipReason
    {
        $color = $sheet->resolve('--phil-color-'.$token, $scheme);

        return $color instanceof Oklch ? ColorInput::format($color) : SkipReason::Unsupported;
    }

    /**
     * The radius shadcn derives its others from is its large one.
     */
    private function radius(TokenSheet $sheet): ?string
    {
        $radius = Calc::evaluate('var(--phil-radius-lg)', $sheet->value(...));

        return $radius instanceof Quantity && \in_array($radius->unit, ['px', 'rem'], true) ? $this->length($radius->value, $radius->unit) : null;
    }

    /**
     * The unit of the radii of phil-ux, whose large one is four units.
     */
    private function radiusUnit(string $value): ?string
    {
        if (1 !== preg_match('/^(\d{0,4}(?:\.\d{1,6})?)(px|rem)$/', $value, $match) || !is_numeric($match[1])) {
            return '0' === $value ? '0rem' : null;
        }

        return \sprintf('calc(%s * var(--phil-scale-radius))', $this->length($match[1] / 4, $match[2]));
    }

    private function length(float $value, string $unit): string
    {
        return rtrim(rtrim(\sprintf('%.6F', $value), '0'), '.').$unit;
    }
}
