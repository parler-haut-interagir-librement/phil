<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastColor;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * @internal the six properties of a role painted from the tones of its hue. Each text starts on the tone phil-ux gives
 *           it and moves away from its background until it reaches the contrast asked for, in every state.
 */
final readonly class RoleGrid
{
    private const array ON_QUIET = ['light' => [30, 20, 15, 10, 5], 'dark' => [90, 95, 99]];

    private const array LINK = ['light' => [40, 30, 20, 15, 10, 5], 'dark' => [70, 80, 90, 95, 99]];

    private const array FILL_LOUD = ['light' => [40, 30, 20], 'dark' => [70, 80, 90]];

    private const array ON_LOUD = ['light' => [95, 99], 'dark' => [10, 5]];

    private FillStates $states;

    public function __construct(private TokenSheet $sheet, private string $role, private float $minimum)
    {
        $this->states = FillStates::of($sheet);
    }

    /**
     * @return array{array<string, string>, list<Scheme>} the declarations, and the schemes whose loud fill is not
     *                                                    exactly the colour
     *
     * @throws InvalidColor
     */
    public function paint(Oklch $color): array
    {
        $fill = [];
        $on = [];
        $quiet = [];
        $moved = [];

        foreach (Scheme::cases() as $scheme) {
            [$fill[$scheme->value], $on[$scheme->value], $exact] = $this->loud($color, $scheme);
            $quiet[$scheme->value] = $this->textOnQuiet($scheme);

            if (!$exact) {
                $moved[] = $scheme;
            }
        }

        $prefix = '--phil-color-'.$this->role.'-';

        return [[
            $prefix.'fill-quiet' => $this->both($this->tone(95), $this->tone(20)),
            $prefix.'fill-loud' => $this->both($fill['light'], $fill['dark']),
            $prefix.'border-quiet' => $this->both($this->tone(80), $this->tone(30)),
            $prefix.'border-loud' => $this->both($this->tone(50), $this->tone(60)),
            $prefix.'on-quiet' => $this->both($quiet['light'], $quiet['dark']),
            $prefix.'on-loud' => $this->both($on['light'], $on['dark']),
        ], $moved];
    }

    /**
     * The links of the page, in the tones of this role.
     *
     * @throws InvalidColor
     */
    public function link(): string
    {
        $links = [];

        foreach (Scheme::cases() as $scheme) {
            $links[$scheme->value] = $this->firstTone(self::LINK[$scheme->value], $scheme, fn (Oklch $text): bool => $this->states->standsOut($text, $scheme, $this->minimum));
        }

        return $this->both($links['light'], $links['dark']);
    }

    /**
     * @return array{string, string, bool} the fill, its text, and whether the fill is exactly the colour
     *
     * @throws InvalidColor
     */
    private function loud(Oklch $color, Scheme $scheme): array
    {
        $shown = Scheme::Dark === $scheme
            ? $this->states->lightened($color, $scheme, minimum: $this->minimum)
            : ($this->states->isUsable($color, $scheme, minimum: $this->minimum) ? $color : null);

        if ($shown instanceof Oklch) {
            return [ColorInput::format($shown), $this->textOnLoud($shown, $scheme) ?? ColorInput::format($this->states->textOn($shown, $scheme, $this->minimum)), $shown === $color];
        }

        foreach (self::FILL_LOUD[$scheme->value] as $number) {
            $fill = $this->color($number, $scheme);
            $text = $fill instanceof Oklch && $this->states->standsOut($fill, $scheme) ? $this->textOnLoud($fill, $scheme) : null;

            if (null !== $text) {
                return [$this->tone($number), $text, false];
            }
        }

        $last = array_last(self::FILL_LOUD[$scheme->value]);

        return [$this->tone($last), Scheme::Light === $scheme ? ContrastColor::WHITE : ContrastColor::BLACK, false];
    }

    /**
     * @throws InvalidColor
     */
    private function textOnLoud(Oklch $fill, Scheme $scheme): ?string
    {
        // Both ends of the hue: a pale colour kept in the light scheme takes a dark text, and the reverse.
        foreach ([...self::ON_LOUD[$scheme->value], ...self::ON_LOUD[Scheme::Light === $scheme ? 'dark' : 'light']] as $number) {
            $text = $this->color($number, $scheme);

            if ($text instanceof Oklch && $this->states->reaches($text, $fill, $scheme, $this->minimum)) {
                return $this->tone($number);
            }
        }

        return null;
    }

    /**
     * @throws InvalidColor
     */
    private function textOnQuiet(Scheme $scheme): string
    {
        $quiet = $this->color(Scheme::Light === $scheme ? 95 : 20, $scheme);

        return $this->firstTone(
            self::ON_QUIET[$scheme->value],
            $scheme,
            fn (Oklch $text): bool => $quiet instanceof Oklch
                && $this->states->reaches($text, $quiet, $scheme, $this->minimum)
                && $this->states->standsOut($text, $scheme, $this->minimum),
        );
    }

    /**
     * The first tone that holds, or the furthest: the contrast rule then says what is missing.
     *
     * @param non-empty-list<int>   $numbers
     * @param callable(Oklch): bool $holds
     *
     * @throws InvalidColor
     */
    private function firstTone(array $numbers, Scheme $scheme, callable $holds): string
    {
        foreach ($numbers as $number) {
            $color = $this->color($number, $scheme);

            if ($color instanceof Oklch && $holds($color)) {
                return $this->tone($number);
            }
        }

        return $this->tone(array_last($numbers));
    }

    /**
     * @throws InvalidColor
     */
    private function color(int $number, Scheme $scheme): ?Oklch
    {
        return $this->sheet->resolve(\sprintf('--phil-%s-%02d', $this->role, $number), $scheme);
    }

    private function tone(int $number): string
    {
        return \sprintf('var(--phil-%s-%02d)', $this->role, $number);
    }

    private function both(string $light, string $dark): string
    {
        return $light === $dark ? $light : \sprintf('light-dark(%s, %s)', $light, $dark);
    }
}
