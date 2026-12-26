# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/theme-builder` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-26

### Added

- `ColorInput`: a colour typed as `#rgb`, `#rrggbb` or `oklch(L C H)`, read as OKLCH rounded to the digits written;
  64 characters at most; a translucent colour, a negative chroma or a colour outside the sRGB gamut refused with
  `InvalidColorInput`, whose `$problem` says why.
- `ThemeBuilder::brand()`: the loud fill of a role painted in one colour, or one per scheme with `light-dark()`. The text
  on it reads at rest, under the pointer and pressed: the role's own, or white or black. One colour alone is lightened in
  the dark scheme, its hue kept, where it would not read.
- `ThemeBuilder::suggest()`: the nearest colour of the same hue that works.
- `ThemeBuilder::palette()`: thirteen tones from one colour or two, the role `brand`, the links and a role `accent`, their
  texts at 4.5:1 or 7:1 (`ContrastTarget`), as the colours are written and as a screen of 8 bits a channel shows them.
- `ThemeBuilder::theme()`: a theme kept by the application, checked again.
- The whole theme checked by `ContrastRule` of phil/ux-css 0.9; `css()` refuses a failing theme with `InaccessibleTheme`,
  `Theme::scopedCss()` previews it on one part of a page.
- `BackgroundChoices`: the backgrounds a theme names, with the contrast of their text. `ReadablePairs`: the pairs of tones
  with enough contrast.
- `DtcgFormat` and `ShadcnFormat`: a theme written and read as design tokens (DTCG 2025.10) and as the variables of
  shadcn/ui; what is not read is named with its reason.
- The theme page, usable without JavaScript, with its preview in both schemes and its English and French texts, and two
  Stimulus controllers: a colour chosen in OKLCH with native sliders, and the preview drawn again as it changes.
- `ContrastColor::against()`: white or black, as CSS `contrast-color()` gives.
- The fuzz targets `color-input`, `dtcg-format` and `shadcn-format`.
