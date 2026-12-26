# Files

A theme is written to and read from two formats besides its stylesheet. A theme read is checked like any other, on the
tokens of the builder.

## Design tokens

`DtcgFormat` follows the format of the Design Tokens Community Group, 2025.10, as phil/ux-css writes its own tokens:

```php
use Phil\ThemeBuilder\Format\DtcgFormat;

$format = new DtcgFormat($builder);

$json = $format->write($palette->theme);         // the overrides
$json = $format->write($palette->theme, true);   // every token, with the overrides

$imported = $format->read($json);
$imported->theme->isAccessible();
$imported->skipped;                              // ['brand.40' => SkipReason::OutsideSrgb, …]
```

`--phil-color-text-muted` is the token `text-muted` of the group `color`. The value of the dark scheme, for which the
format has no place, is in the extension `ca.ph-il.phil-ux` of the token. An override of no type of the format, such as
`65ch`, is not written.

Read: colours in `oklch` and `srgb`, dimensions in `px` and `rem`, durations, numbers, font weights and families, cubic
Béziers, shadows, and aliases such as `{brand.40}`. Left out and named in `skipped`: a token no sheet declares, another
colour space or type, a dark value on anything but a colour, a colour outside sRGB, and a translucent one where the theme
has an opaque one. `$ref` and `$extends` are not followed.

## shadcn/ui

`ShadcnFormat` writes the variables of shadcn/ui, `:root` for the light scheme and `.dark` for the dark one, and reads them
back:

```php
use Phil\ThemeBuilder\Format\ShadcnFormat;

$format = new ShadcnFormat($builder);
$css = $format->write($palette->theme);
$imported = $format->read($css);
```

Read: `background`, `foreground`, `card`, `primary`, `secondary`, `accent`, `destructive`, their `-foreground`,
`muted-foreground`, `border`, `ring` and `radius`, in OKLCH or hexadecimal. The others are written only, `chart-1` to
`chart-5` and `sidebar-*` among them: each is a second name of a token. A translucent colour becomes the opaque one seen
over the background. `card-foreground` is written only too, phil-ux having one text for the page.

`--radius` is the large radius of phil-ux; give the builder `dimensions.css` for it to be written and read.

## Limits

A design tokens file has 512 KiB and 2000 tokens at most, a stylesheet 128 KiB; beyond, or on a file of another format,
`read()` throws `UnreadableThemeFile`. Nothing of a file reaches the stylesheet as it was written: numbers are written again
from their values, names are checked.

A group whose path passes 256 bytes is not entered: `skipped` names it once, cut, for all it holds.

## Keeping a theme

Keep `$theme->declarations`, a map of strings, and build the theme again from it with `theme()`. It is then checked on the
tokens as they are today, after an update of phil/ux-css for instance:

```php
$theme = $builder->theme($declarations);

if ($theme->isAccessible()) {
    file_put_contents('public/theme.css', $theme->css());
}
```

`theme()` takes custom properties named `--phil-…` only, and refuses with `InvalidDeclaration` a value that would end its
declaration, leave a parenthesis or a quote open, or load a file.
