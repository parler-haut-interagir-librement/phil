<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\ThemeBuilder\Exception\InvalidDeclaration;
use Phil\ThemeBuilder\Exception\UnknownRole;
use Phil\ThemeBuilder\Internal\FillStates;
use Phil\ThemeBuilder\Internal\Ramp;
use Phil\ThemeBuilder\Internal\RoleGrid;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Pair;
use Phil\UxCss\Contrast\Violation;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Exception\UnreadableSheet;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * Builds a theme on the token sheets of phil-ux, and checks it with their contrast rule before anything is written.
 */
final readonly class ThemeBuilder
{
    private const int MAX_DECLARATIONS = 2000;

    /** @internal the longest value of an override, in bytes */
    public const int MAX_VALUE_LENGTH = 1024;

    /** Quotes, parentheses and brackets closed: one left open would take the declarations after it with it. */
    private const string BALANCED = '/^((?:[^()\[\]"\']++|"[^"]*+"|\'[^\']*+\'|\((?1)\)|\[(?1)\])*+)$/D';

    /**
     * @param list<string> $sheets the CSS of the token sheets, in cascade order
     */
    public function __construct(
        private array $sheets,
        private ContrastRule $rule = new ContrastRule(),
    ) {
    }

    /**
     * @throws UnreadableSheet
     */
    public static function fromFiles(string ...$paths): self
    {
        return self::fromList($paths);
    }

    /**
     * The same for a list, as a parameter of a container holds it.
     *
     * @param array<string> $paths
     *
     * @throws UnreadableSheet
     */
    public static function fromList(array $paths): self
    {
        $sheets = [];

        foreach ($paths as $path) {
            $contents = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

            if (false === $contents) {
                throw UnreadableSheet::at($path);
            }

            $sheets[] = $contents;
        }

        return new self($sheets);
    }

    /**
     * The tokens the themes start from.
     */
    public function sheet(): TokenSheet
    {
        return TokenSheet::fromCss(...$this->sheets);
    }

    /**
     * Paints the loud fill of a role in a colour a person typed, one for both schemes or one for each.
     *
     * With one colour, the dark scheme shows it lightened, its hue kept, when it would be lost on the dark surfaces or
     * no text would read on it. The role keeps its own `on-loud` when it reaches 4.5:1 on the new fill at rest, under
     * the pointer and pressed, in both schemes; otherwise `on-loud` falls back to white or black, whichever reads in
     * the three states, scheme by scheme. The whole theme is then checked: what still fails is reported, never
     * corrected behind the person's back, and `suggest()` gives the nearest colour that works.
     *
     * @throws InvalidColorInput
     * @throws UnknownRole
     * @throws InvalidColor      when a token sheet holds a malformed OKLCH colour
     */
    public function brand(string $color, ?string $darkColor = null, string $role = 'brand'): BrandTheme
    {
        $light = ColorInput::parse($color);
        $dark = null === $darkColor ? null : ColorInput::parse($darkColor);

        $base = $this->sheet();
        $this->assertRole($base, $role);

        $onName = '--phil-color-'.$role.'-on-loud';
        $states = FillStates::of($base);
        $shownInDark = $dark ?? $states->lightened($light, Scheme::Dark) ?? $light;
        $fills = [Scheme::Light->value => $light, Scheme::Dark->value => $shownInDark];
        $declarations = ['--phil-color-'.$role.'-fill-loud' => $this->perScheme($fills)];

        $keepsItsOwn = array_all(Scheme::cases(), static function (Scheme $scheme) use ($base, $onName, $fills, $states): bool {
            $on = $base->resolve($onName, $scheme);

            return $on instanceof Oklch && $states->reaches($on, $fills[$scheme->value], $scheme);
        });

        if (!$keepsItsOwn) {
            $declarations[$onName] = $this->perScheme([
                Scheme::Light->value => $states->textOn($light, Scheme::Light),
                Scheme::Dark->value => $states->textOn($shownInDark, Scheme::Dark),
            ]);
        }

        return new BrandTheme(
            $role,
            $declarations,
            $this->rule->check($this->with($declarations)),
            !$keepsItsOwn,
            !$dark instanceof Oklch && $shownInDark !== $light,
        );
    }

    /**
     * The colour nearest to the one typed, darker or lighter, its hue kept, that can paint the loud fill of a role in a
     * scheme: the colour itself when it already can, null when no lightness of this hue can.
     *
     * @throws InvalidColorInput
     * @throws UnknownRole
     * @throws InvalidColor
     */
    public function suggest(string $color, Scheme $scheme = Scheme::Light, string $role = 'brand', ContrastTarget $target = ContrastTarget::AA): ?string
    {
        $typed = ColorInput::parse($color);
        $base = $this->sheet();
        $this->assertRole($base, $role);

        $near = FillStates::of($base)->nearest($typed, $scheme, $target->ratio());

        return $near instanceof Oklch ? ColorInput::format($near) : null;
    }

    /**
     * Generates the tones of one colour, or of two, and paints the roles from them: the first gives the palette and the
     * role `brand`, with the links; the second a role `accent` that phil-ux does not have.
     *
     * The colour typed is the loud fill of its role wherever a text reads on it; elsewhere a lighter one of the same
     * hue in the dark scheme, or a tone of the palette, stands for it, and `PaletteTheme::$moved` says where. A tone
     * keeps the chroma sRGB and the contrast rule of the palette leave it.
     *
     * @throws InvalidColorInput
     * @throws UnknownRole
     * @throws InvalidColor
     */
    public function palette(string $brand, ?string $accent = null, ContrastTarget $target = ContrastTarget::AA): PaletteTheme
    {
        $colors = ['brand' => ColorInput::parse($brand)];

        if (null !== $accent) {
            $colors['accent'] = ColorInput::parse($accent);
        }

        $sheet = $this->sheet();
        $this->assertRole($sheet, 'brand');

        $declarations = [];
        $moved = [];

        foreach ($colors as $role => $color) {
            $declarations = [...$declarations, ...Ramp::of($role, $color, $sheet)];
            $sheet = $this->with($declarations);

            $grid = new RoleGrid($sheet, $role, $target->ratio());
            [$painted, $moved[$role]] = $grid->paint($color);
            $declarations = [...$declarations, ...$painted];

            if ('brand' === $role) {
                $declarations['--phil-color-link'] = $grid->link();
            }

            $sheet = $this->with($declarations);
        }

        $violations = $this->rule->check($sheet);

        if (ContrastTarget::AA !== $target) {
            $violations = [...$violations, ...$this->belowTarget($sheet, array_keys($colors), $target)];
        }

        return new PaletteTheme(new Theme($declarations, $violations, $sheet), $target, $moved);
    }

    /**
     * A theme from its overrides — read from a file, or kept by the application —, checked again on the tokens as they
     * are today.
     *
     * @param array<array-key, string> $declarations the values by custom property
     *
     * @throws InvalidDeclaration
     * @throws InvalidColor
     */
    public function theme(array $declarations): Theme
    {
        if (\count($declarations) > self::MAX_DECLARATIONS) {
            throw InvalidDeclaration::tooMany(self::MAX_DECLARATIONS);
        }

        $overrides = [];

        foreach ($declarations as $name => $value) {
            if (!\is_string($name) || 1 !== preg_match('/^--phil-[A-Za-z0-9_-]{1,100}$/D', $name)) {
                throw InvalidDeclaration::name();
            }

            // Nothing that ends the declaration, opens a comment, escapes, or loads a file.
            if ('' === trim($value) || \strlen($value) > self::MAX_VALUE_LENGTH || 1 === preg_match('/[;{}<>@\\\\\x00-\x1f]|\/\*|\*\/|(?:url|image|image-set|src)\s*\(/i', $value) || 1 !== preg_match(self::BALANCED, $value)) {
                throw InvalidDeclaration::value($name);
            }

            $overrides[$name] = trim($value);
        }

        $sheet = $this->with($overrides);

        return new Theme($overrides, $this->rule->check($sheet), $sheet);
    }

    /**
     * The pairs of text of the generated roles below a target stricter than the contrast rule's, but not below the rule,
     * which reports those itself.
     *
     * @param list<string> $roles
     *
     * @return array<int, Violation>
     *
     * @throws InvalidColor
     */
    private function belowTarget(TokenSheet $sheet, array $roles, ContrastTarget $target): array
    {
        $texts = ['--phil-color-link'];

        foreach ($roles as $role) {
            $texts[] = '--phil-color-'.$role.'-on-quiet';
            $texts[] = '--phil-color-'.$role.'-on-loud';
        }

        $strict = [];

        foreach (new ContrastRule()->pairs($sheet) as $pair) {
            if (ContrastRule::TEXT === $pair->minimum && \in_array($pair->foreground, $texts, true)) {
                $strict[] = new Pair($pair->foreground, $pair->background, $target->ratio(), $pair->state);
            }
        }

        return array_filter(
            new ContrastRule($strict)->check($sheet),
            static fn (Violation $violation): bool => $violation->minimum === $target->ratio() && $violation->ratio >= ContrastRule::TEXT,
        );
    }

    /**
     * @throws UnknownRole
     */
    private function assertRole(TokenSheet $sheet, string $role): void
    {
        $roles = $sheet->roles();

        if (!\in_array($role, $roles, true)) {
            throw UnknownRole::named($role, $roles);
        }
    }

    /**
     * @param array<string, string> $declarations
     */
    private function with(array $declarations): TokenSheet
    {
        return TokenSheet::fromCss(...[...$this->sheets, $this->declare($declarations)]);
    }

    /**
     * @param array<string, Oklch> $colors by scheme
     */
    private function perScheme(array $colors): string
    {
        $light = ColorInput::format($colors[Scheme::Light->value]);
        $dark = ColorInput::format($colors[Scheme::Dark->value]);

        return $light === $dark ? $light : \sprintf('light-dark(%s, %s)', $light, $dark);
    }

    /**
     * The declarations alone: `TokenSheet` reads them wherever they stand.
     *
     * @param array<string, string> $declarations
     */
    private function declare(array $declarations): string
    {
        $css = '';

        foreach ($declarations as $name => $value) {
            $css .= $name.': '.$value.';';
        }

        return $css;
    }
}
