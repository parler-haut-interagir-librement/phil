# phil/theme-builder

**A theme on PHIL UX design tokens: a brand colour typed by a person, its text falling back to what contrast-color()
gives, every pair checked by the contrast rule before the stylesheet is written.**

phil/theme-builder composes a theme on the token sheets of
[phil/ux-css](https://github.com/parler-haut-interagir-librement/ux-css), from one colour or two, and gives back the
overrides to load after the tokens, or the pairs that fail.

- **A colour as people type it**: `#rrggbb` from a colour picker, `#rgb`, or `oklch(L C H)` by hand. It is converted
  to OKLCH and rounded to the digits written, so the colour checked is the colour served. A translucent colour, or one
  outside the sRGB gamut, is refused: its contrast on a screen cannot be known.
- **A text that stays readable**: at rest, under the pointer and pressed. The role keeps its own `on-loud` tone when it
  reaches 4.5:1 in the three states; otherwise `on-loud` takes white or black, scheme by scheme.
- **One colour for both schemes**: where the dark surfaces would swallow it, a lighter colour of the same hue stands for
  it.
- **A whole palette**: thirteen tones from one colour, a second role from another, the links with them, at 4.5:1 or 7:1.
- **The whole theme checked**: `ContrastRule` of phil/ux-css runs on the tokens with the overrides. A failing theme lists
  its violations and refuses to write its stylesheet; the nearest colour that works is suggested, never put in its place
  unsaid.
- **Files**: a theme is written and read as design tokens (DTCG 2025.10) and as the variables of shadcn/ui.
- **A page to choose from**: a colour in OKLCH with native sliders, and a live preview in both schemes. It works without
  JavaScript.

The package stores nothing: where the stylesheet is kept belongs to the application.

## Status

| Part | State |
|---|---|
| The colour typed, read as OKLCH, checked and rounded | Implemented, tested and fuzzed |
| The theme checked by `ContrastRule` before its stylesheet is written | Implemented and tested |
| The loud fill of a role and its text, readable in every state | Implemented and tested |
| The palette, the named backgrounds, the readable pairs | Implemented and tested |
| The DTCG and shadcn/ui files | Implemented, tested and fuzzed |
| The theme page, its preview and its scripts | Implemented and tested, in a browser too |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, a first theme. |
| [Palette](doc/palette.md) | A palette from one colour or two, backgrounds and pairs that read. |
| [Files](doc/files.md) | Design tokens and shadcn/ui, written and read; keeping a theme. |
| [Theme page](doc/page.md) | The services, the routes, the scripts and the preview. |
| [Extension points](doc/extension-points.md) | What an application may change, and when it is stable. |
| [Testing](doc/testing.md) | The tests, the fuzz targets, testing code that builds a theme. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/theme-builder
```

```php
use Phil\ThemeBuilder\ThemeBuilder;

$tokens = 'vendor/phil/ux-css/css/tokens/';
$theme = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css')->brand('#c64600', '#ff8f4f');

if (!$theme->isAccessible()) {
    // Show the person each failing pair: (string) $violation names it, its scheme and its ratio.
    return $theme->violations;
}

file_put_contents('public/theme.css', $theme->css());
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, phil/ux-css, Twig, and the DependencyInjection, HttpFoundation, Routing and Security
components of Symfony, which the theme page uses.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
