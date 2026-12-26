# Theme page

A page where a person chooses one colour or two and sees the theme in both schemes, with what fails and the files to take
away. It writes nothing: a choice is in the address, which can be shared, and the application keeps the file it wants.

The package is a library, not a bundle: the application imports its files. The page also needs `symfony/twig-bridge` and
`symfony/translation`.

## Services and routes

```yaml
# config/services.yaml
imports:
    - { resource: '../vendor/phil/theme-builder/config/services.php' }

parameters:
    # Only what differs. These are the defaults.
    phil_theme_builder.sheets:
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/palette.css'
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/colors.css'
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/dimensions.css'
    phil_theme_builder.attribute: ROLE_ADMIN
    phil_theme_builder.layout: '@PhilThemeBuilder/layout.html.twig'
```

| Parameter | Role |
|---|---|
| `sheets` | The token sheets, in cascade order. Add the site's own last, so that a theme is checked on what the site serves |
| `attribute` | The role, or the attribute of a voter, asked on every address. `null` asks nothing: only for a page guarded otherwise |
| `layout` | The template the page extends, with the blocks `title` and `content`. The default one loads no style sheet and no script: name the application's own to see the preview dressed |

`ThemeBuilder`, `DtcgFormat` and `ShadcnFormat` are then services the application can inject.

```yaml
# config/routes/phil_theme_builder.yaml
phil_theme_builder:
    resource: '../../vendor/phil/theme-builder/config/routes.php'
    prefix: /admin/theme
```

Put the prefix behind the firewall. Without Symfony's security, the page refuses everyone unless the attribute is `null`.

## Templates and translations

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/vendor/phil/theme-builder/templates': PhilThemeBuilder

# config/packages/translation.yaml
framework:
    translator:
        paths: ['%kernel.project_dir%/vendor/phil/theme-builder/translations']
```

The preview shows buttons, badges, a notice and a field as phil-ux dresses them. To show the recipes of the site instead,
name a directory of the application first, with its own `_preview.html.twig`:

```yaml
twig:
    paths:
        '%kernel.project_dir%/templates/theme': PhilThemeBuilder
        '%kernel.project_dir%/vendor/phil/theme-builder/templates': PhilThemeBuilder
```

## Scripts and styles

With AssetMapper and StimulusBundle:

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ~
            vendor/phil/theme-builder/assets/src: '@phil/theme-builder'
            vendor/phil/theme-builder/assets/styles: '@phil/theme-builder-styles'
```

```json
{
    "controllers": {
        "@phil/theme-builder": {
            "color-input": { "enabled": true, "fetch": "lazy" },
            "preview": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

The second block goes in `assets/controllers.json`. The layout of the application loads its import map, phil-ux and the
style sheet of the page:

```twig
<link rel="stylesheet" href="{{ asset('@phil/theme-builder-styles/theme-builder.css') }}">
```

Without JavaScript, the page works with the colour well of the browser and its button. With it, a colour is a text and three
native sliders — lightness, chroma, hue —, each read aloud in words, with a warning on a colour screens cannot show, and
the preview follows.

The preview is painted by a style sheet of its own address, in the class `phil-theme-preview`; the page needs no inline
style and no inline script in the Content Security Policy, but `style-src 'self'` and `connect-src 'self'`.
