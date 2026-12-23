<?php

declare(strict_types=1);

namespace Phil\UxCss\Contrast;

use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * The contrast rule of phil-ux, checked on a token sheet — the package's own, or the same with a site's overrides.
 *
 * - **The palette**: every tone fits in sRGB, and two tones whose numbers differ by 50 or more reach 4.5:1, by 40 or
 *   more 3:1, whatever their hues.
 * - **The page**, in both schemes: the text, the muted text and the links reach 4.5:1 on the surface and on the raised
 *   surface, the surface 4.5:1 on the text (an inverted tooltip), and the focus ring 3:1 on both surfaces; the two
 *   highest levels of the activity calendar reach 3:1 on the surface, and two levels apart reach 3:1 on each other.
 * - **The grid**, in both schemes, for every role: `on-quiet` on `fill-quiet`, `on-loud` on `fill-loud` and `on-quiet`
 *   on both surfaces (a ghost or outlined control, an error message) reach 4.5:1; `border-loud` and `fill-loud` (a
 *   control's edge, a gauge, a switch) reach 3:1 on both surfaces.
 * - **The states**, in both schemes, for every role: under the pointer and pressed, `on-loud` on `fill-loud` and
 *   `on-quiet` on `fill-quiet` still reach 4.5:1, the fill mixed towards the text of the page; the text of the page, a
 *   link or a row under the pointer, 4.5:1 on `fill-quiet`; the focus ring, drawn inside a row, 3:1 on `fill-quiet`;
 *   disabled, both pairs and the text on the surface reach 3:1, which WCAG does not ask, so that they can be read.
 * - **The pairs a site adds**, through the constructor, in the state they name.
 *
 * The states read `--phil-mix-hover`, `--phil-mix-active` and `--phil-opacity-disabled` where the sheet declares them,
 * else the values of phil-ux.
 */
final readonly class ContrastRule
{
    /**
     * Text of normal size, WCAG 2.2 success criterion 1.4.3.
     */
    public const float TEXT = 4.5;

    /**
     * Large text, borders, icons and focus rings, success criteria 1.4.3 and 1.4.11.
     */
    public const float NON_TEXT = 3.0;

    private const string SURFACE = '--phil-color-surface';

    private const string TEXT_COLOR = '--phil-color-text';

    private const string FOCUS = '--phil-color-focus';

    /**
     * @param list<Pair> $extraPairs
     */
    public function __construct(private array $extraPairs = [])
    {
    }

    /**
     * @return list<Violation>
     *
     * @throws InvalidColor
     */
    public function check(TokenSheet $sheet): array
    {
        return [...$this->checkPalette($sheet), ...$this->checkPairs($sheet)];
    }

    /**
     * The pairs checked on this sheet: those of the page, those of each role of the grid, then the extra ones.
     *
     * @return list<Pair>
     */
    public function pairs(TokenSheet $sheet): array
    {
        $surface = self::SURFACE;
        $raised = '--phil-color-surface-raised';
        $pairs = [
            new Pair(self::TEXT_COLOR, $surface, self::TEXT),
            new Pair(self::TEXT_COLOR, $raised, self::TEXT),
            new Pair('--phil-color-text-muted', $surface, self::TEXT),
            new Pair('--phil-color-text-muted', $raised, self::TEXT),
            new Pair('--phil-color-link', $surface, self::TEXT),
            new Pair('--phil-color-link', $raised, self::TEXT),
            new Pair($surface, self::TEXT_COLOR, self::TEXT),
            new Pair(self::FOCUS, $surface, self::NON_TEXT),
            new Pair(self::FOCUS, $raised, self::NON_TEXT),
            new Pair('--phil-color-activity-3', $surface, self::NON_TEXT),
            new Pair('--phil-color-activity-4', $surface, self::NON_TEXT),
            new Pair('--phil-color-activity-3', '--phil-color-activity-1', self::NON_TEXT),
            new Pair('--phil-color-activity-4', '--phil-color-activity-2', self::NON_TEXT),
            new Pair(self::TEXT_COLOR, $surface, self::NON_TEXT, State::Disabled),
        ];

        foreach ($sheet->roles() as $role) {
            $prefix = '--phil-color-'.$role;
            $pairs[] = new Pair($prefix.'-on-quiet', $prefix.'-fill-quiet', self::TEXT);
            $pairs[] = new Pair($prefix.'-on-loud', $prefix.'-fill-loud', self::TEXT);
            $pairs[] = new Pair($prefix.'-on-quiet', $surface, self::TEXT);
            $pairs[] = new Pair($prefix.'-on-quiet', $raised, self::TEXT);
            $pairs[] = new Pair($prefix.'-border-loud', $surface, self::NON_TEXT);
            $pairs[] = new Pair($prefix.'-border-loud', $raised, self::NON_TEXT);
            $pairs[] = new Pair($prefix.'-fill-loud', $surface, self::NON_TEXT);
            $pairs[] = new Pair($prefix.'-fill-loud', $raised, self::NON_TEXT);
            $pairs[] = new Pair(self::TEXT_COLOR, $prefix.'-fill-quiet', self::TEXT);
            $pairs[] = new Pair(self::FOCUS, $prefix.'-fill-quiet', self::NON_TEXT);

            foreach (['quiet', 'loud'] as $part) {
                $pairs[] = new Pair($prefix.'-on-'.$part, $prefix.'-fill-'.$part, self::TEXT, State::Hover);
                $pairs[] = new Pair($prefix.'-on-'.$part, $prefix.'-fill-'.$part, self::TEXT, State::Active);
                $pairs[] = new Pair($prefix.'-on-'.$part, $prefix.'-fill-'.$part, self::NON_TEXT, State::Disabled);
            }
        }

        return [...$pairs, ...$this->extraPairs];
    }

    /**
     * @return list<Violation>
     *
     * @throws InvalidColor
     */
    private function checkPalette(TokenSheet $sheet): array
    {
        $violations = [];
        $tones = $sheet->tones();

        foreach ($tones as $tone) {
            if (!$tone->color->isInSrgbGamut()) {
                $violations[] = new Violation($tone->name(), $tone->name(), null, null, 0.0, 'outside the sRGB gamut');
            }
        }

        foreach ($tones as $light) {
            foreach ($tones as $dark) {
                $difference = $light->number - $dark->number;
                $minimum = match (true) {
                    $difference >= 50 => self::TEXT,
                    $difference >= 40 => self::NON_TEXT,
                    default => null,
                };

                if (null === $minimum) {
                    continue;
                }

                $ratio = $light->color->contrastWith($dark->color);

                if ($ratio < $minimum) {
                    $violations[] = new Violation($dark->name(), $light->name(), null, $ratio, $minimum, \sprintf(
                        '%.2f:1, below the %.1f:1 two tones %d apart must reach',
                        $ratio,
                        $minimum,
                        $difference,
                    ));
                }
            }
        }

        return $violations;
    }

    /**
     * @return list<Violation>
     *
     * @throws InvalidColor
     */
    private function checkPairs(TokenSheet $sheet): array
    {
        $violations = [];

        foreach ($this->pairs($sheet) as $pair) {
            foreach (Scheme::cases() as $scheme) {
                $foreground = $sheet->resolve($pair->foreground, $scheme);
                $background = $sheet->resolve($pair->background, $scheme);

                if (!$foreground instanceof Oklch || !$background instanceof Oklch) {
                    $violations[] = new Violation($pair->foreground, $pair->background, $scheme, null, $pair->minimum, \sprintf(
                        '%s does not resolve to an OKLCH colour',
                        $foreground instanceof Oklch ? $pair->background : $pair->foreground,
                    ), $pair->state);

                    continue;
                }

                $seen = $this->seen($sheet, $foreground, $background, $pair->state, $scheme);

                if (\is_string($seen)) {
                    $violations[] = new Violation($pair->foreground, $pair->background, $scheme, null, $pair->minimum, $seen, $pair->state);

                    continue;
                }

                $ratio = $seen[0]->contrastWith($seen[1]);

                if ($ratio < $pair->minimum) {
                    $violations[] = new Violation($pair->foreground, $pair->background, $scheme, $ratio, $pair->minimum, \sprintf(
                        '%.2f:1, below %.1f:1',
                        $ratio,
                        $pair->minimum,
                    ), $pair->state);
                }
            }
        }

        return $violations;
    }

    /**
     * The foreground and the background as the state shows them, or why they cannot be told.
     *
     * @return array{Oklch, Oklch}|string
     *
     * @throws InvalidColor
     */
    private function seen(TokenSheet $sheet, Oklch $foreground, Oklch $background, State $state, Scheme $scheme): array|string
    {
        if (State::Rest === $state) {
            return [$foreground, $background];
        }

        [$property, $default, $towards] = match ($state) {
            State::Hover => ['--phil-mix-hover', 0.12, self::TEXT_COLOR],
            State::Active => ['--phil-mix-active', 0.24, self::TEXT_COLOR],
            State::Disabled => ['--phil-opacity-disabled', 0.62, self::SURFACE],
        };

        $share = $sheet->has($property) ? $this->share((string) $sheet->value($property)) : $default;

        if (null === $share) {
            return $property.' is neither a number nor a percentage from 0 to 1';
        }

        $colour = $sheet->resolve($towards, $scheme);

        if (!$colour instanceof Oklch) {
            return $towards.' does not resolve to an OKLCH colour';
        }

        return State::Disabled === $state
            ? [$foreground->over($colour, $share), $background->over($colour, $share)]
            : [$foreground, $background->mixedWith($colour, $share)];
    }

    private function share(string $value): ?float
    {
        if (1 !== preg_match('/^\d*\.?\d+%?\z/', $value)) {
            return null;
        }

        $share = (float) $value / (str_ends_with($value, '%') ? 100 : 1);

        return $share <= 1.0 ? $share : null;
    }
}
