# Palette

`palette()` generates the tones of a colour and paints the roles from them:

```php
use Phil\ThemeBuilder\ContrastTarget;

$palette = $builder->palette('#1a5fb4');                                  // the brand
$palette = $builder->palette('#1a5fb4', '#7a3e9d');                       // and a role `accent`
$palette = $builder->palette('#1a5fb4', target: ContrastTarget::AAA);     // texts at 7:1

$palette->theme->isAccessible();
$palette->theme->css();
```

## The tones

Each colour gives thirteen tones, numbered by their lightness as in phil-ux: `--phil-brand-05` to `--phil-brand-99`, and
`--phil-accent-05` to `--phil-accent-99` for the second. A tone keeps the hue of the colour and as much of its chroma as
sRGB and the rule of the palette leave it: two tones whose numbers differ by 50 reach 4.5:1, by 40 they reach 3:1, whatever
their hues.

## The roles

The first colour paints the role `brand` and the links; the second a role `accent` that phil-ux does not have, with the
same six properties: `--phil-color-accent-fill-loud`, `--phil-color-accent-on-loud` and the rest.

The loud fill is the colour typed wherever it reaches 3:1 on the surfaces and a text reads on it in every state. Elsewhere
another tone stands for it: in the dark scheme the nearest lighter one of the same hue, in the light scheme a tone of the
palette. `$palette->moved` lists those schemes by role, and `$palette->showsExactly('brand', Scheme::Light)` answers for
one.

The contrast is measured on the colours as they are written and as a screen of 8 bits a channel shows them, the lower of
the two counting: the tools that audit a page measure the second.

`ContrastTarget` is what the texts of these roles and the links must reach, `AA` (4.5:1) or `AAA` (7:1). The other tokens
of the page keep what phil-ux gives them.

## Backgrounds to choose from

`BackgroundChoices` lists the colours a theme names, so that an editor gives a card one of them rather than any colour:

```php
use Phil\ThemeBuilder\BackgroundChoices;

foreach (BackgroundChoices::of($palette->theme->sheet) as $choice) {
    $choice->name;          // `surface`, `surface-raised`, `brand-quiet`, `brand-loud`…
    $choice->ratio;         // the contrast of its text, the lower of the two schemes
    $choice->isReadable();  // 4.5:1 or more
    $choice->css();         // `background-color: var(…); color: var(…);`, for the stylesheet of the site
}
```

Keep the name with the content, not the colour: the card then follows the theme. `BackgroundChoices::of($sheet,
'--phil-color-text')` measures one text on every background.

## Pairs that read

`ReadablePairs` gives a designer the pairs of tones with enough contrast, the strongest first:

```php
use Phil\ThemeBuilder\ReadablePairs;
use Phil\UxCss\Contrast\ContrastRule;

ReadablePairs::among($palette->theme->sheet, ['brand', 'neutral']);
ReadablePairs::among($palette->theme->sheet, ['brand'], ContrastRule::NON_TEXT); // with those for large text only
```
