# Installation

## The stylesheet

Every recipe takes its look from phil-ux. Install it once, as its [installation guide](https://github.com/parler-haut-interagir-librement/ux-css/blob/main/doc/installation.md)
explains — `composer require phil/ux-css` with AssetMapper, `npm install @phil/ux-css`, or a copy of
`dist/phil-ux.css` — and link it from the base template.

## Browsers

The recipes aim at [Baseline](https://web.dev/baseline) newly available, as phil-ux does: what the current Chrome, Edge,
Firefox and Safari all have. Its [installation guide](https://github.com/parler-haut-interagir-librement/ux-css/blob/main/doc/installation.md)
lists what only some have, and what the page does without it. The newest features the recipes rely on keep a fallback of
their own: the controllers of `Dialog`, `Sheet`, `AlertDialog` and `Lightbox` run `command` and `commandfor`, of December
2025, and the click on the backdrop of `closedby`, of December 2026, where the browser does not. Without a script, a
recipe still shows its content and submits its field.

## With `ux:install`

The Toolkit downloads a kit from a public GitHub repository, as a zip archive, without authentication. It needs
`symfony/http-client` for that, which it does not install itself:

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
php bin/console ux:install coming-soon --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install logo --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle:v0.1.0
```

The command takes one recipe at a time, and `--kit` the whole address of the kit. For several, repeat it:

```sh
for recipe in badge button card; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

A recipe brings the recipes it depends on: `coming-soon` installs `Logo`, `AnimatedHeadline` and `Illustration`
too. The components go to `templates/components/` and the controllers to `assets/controllers/`, or to the
directories and subdirectory the `ux_toolkit` configuration sets: with a subdirectory `ui`, the copies become
`<twig:ui:Logo>` and `ui--animated-headline`, rewritten by the Toolkit in every copied file. The command prints the
packages the recipes need; it installs none.

`ux:install` reads a kit from GitHub or among the Toolkit's own kits, never from a local path: `--kit=../ux-kit-bundle`
is refused as an invalid kit name.

## The PHP of the image recipes

`Image`, `Picture`, `Logo`, `Gallery` and `Lightbox` call three Twig functions of `phil/ux-kit-bundle`, which is also a
Symfony bundle, and `preload()` of Symfony WebLink; the StimulusBundle registers the `image-preview` controller of a
blurred preview:

```sh
composer require phil/ux-kit-bundle symfony/web-link symfony/stimulus-bundle
```

Symfony Flex registers `Phil\UxKitBundle\PhilUxKitBundle`; without Flex, add it to `config/bundles.php`. Its
configuration lists the hosts whose images a page may show, those under each included; every other host is refused:

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    image:
        hosts: ['images.example.com']
        allow_localhost: false   # true in development only
        check: null              # the debug of the kernel when null
```

`check` logs a warning, on the `phil_ux_kit` channel, for an image whose text alternative is the name of its file or
only says it is an image, and for one without a width or a height; it follows the debug of the kernel unless set.
`image_sources()` reads the assets of AssetMapper, `symfony/asset-mapper`, when it is installed;
`image_filters()` the filter sets of LiipImagine, `liip/imagine-bundle`; `ux_image_props()` the engine of Symfony UX
Image, `symfony/ux-image` with its bundle registered; `image_json_ld()`, which the `structured` prop
of the image recipes calls, writes through `phil/structured-data`. Each stays optional, and the function says so when
its package is missing.

## The recipes a bundle calls

A bundle that draws with the kit requires `phil/ux-kit-bundle` and declares in its `composer.json` the recipes its
templates call; those a recipe depends on come with it:

```json
{
    "extra": {
        "phil-ux-kit": {
            "recipes": ["alert", "button"]
        }
    }
}
```

Its templates name each component with `phil_ux_kit()`, since the application may install the recipes in a subdirectory
and the Toolkit rewrites the names only in the files it copies:

```twig
{% component (phil_ux_kit('Button')) with {type: 'submit'} %}{% block content %}Vote{% endblock %}{% endcomponent %}
```

Nothing copies the recipes into the application by itself. When the container is built, at the first start after a
deployment too, a warning on the `phil_ux_kit` channel lists the declared recipes that are missing, or incomplete, the
packages that call them and the commands to copy:

```text
- button, called by acme/polls-bundle: php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    components:
        subdirectory: null   # that of the UX Toolkit when null; "ui" for <twig:ui:Button>, "" for none
    recipes:
        check: true          # false when classes stand in for the templates of the recipes
```

The subdirectory comes from `ux_toolkit.components.subdirectory`. Where the UX Toolkit is not installed, as in
production when it is a development dependency, say it again in `phil_ux_kit.components.subdirectory`.

## The page of a bundle

`@PhilUxKit/layout.html.twig` is the page the templates of a bundle extend: the stylesheet `phil-ux/phil-ux.css` through
`asset()`, the link to the content, then `main`. It writes no style of its own, so a strict Content Security Policy
holds. A bundle that extends it declares the recipe `skip-link`.

```twig
{% extends '@PhilUxKit/layout.html.twig' %}

{% block title %}Votes{% endblock %}

{% block content %}<h1>Votes</h1>{% endblock %}
```

Its other blocks are `body`, all that `body` holds, `head`, empty, `stylesheets` and `javascripts`, empty. The language
is that of the request. The application replaces the page for every bundle in
`templates/bundles/PhilUxKitBundle/layout.html.twig`.

## Until the repository is published

Copy the files of the recipes the page needs, from this directory, keeping their names:

| Recipe | Copy | To |
|---|---|---|
| Logo | `logo/templates/components/Logo.html.twig` | `templates/components/Logo.html.twig` |
| AnimatedHeadline | `animated-headline/templates/components/AnimatedHeadline.html.twig` | `templates/components/AnimatedHeadline.html.twig` |
| AnimatedHeadline | `animated-headline/assets/controllers/` | `assets/controllers/` |
| Illustration | `illustration/templates/components/Illustration.html.twig` | `templates/components/Illustration.html.twig` |
| Image | `image/templates/components/` | `templates/components/` |
| Image | `image/assets/controllers/` | `assets/controllers/` |
| Gallery | `gallery/templates/components/` | `templates/components/` |
| Lightbox | `lightbox/templates/components/` | `templates/components/` |
| Lightbox | `lightbox/assets/controllers/` | `assets/controllers/` |
| AutosaveStatus | `autosave-status/templates/components/AutosaveStatus.html.twig` | `templates/components/AutosaveStatus.html.twig` |
| ReactionButton | `reaction-button/templates/components/ReactionButton.html.twig` | `templates/components/ReactionButton.html.twig` |
| ReactionPicker | `reaction-picker/templates/components/ReactionPicker.html.twig` | `templates/components/ReactionPicker.html.twig` |
| ComingSoon | `coming-soon/templates/components/ComingSoon.html.twig` | `templates/components/ComingSoon.html.twig` |
| Badge | `badge/templates/components/` | `templates/components/` |
| Button | `button/templates/components/` | `templates/components/` |
| ButtonGroup | `button-group/templates/components/` | `templates/components/` |
| Card | `card/templates/components/` | `templates/components/` |
| Empty | `empty/templates/components/` | `templates/components/` |
| Popover | `popover/templates/components/` | `templates/components/` |
| Popover | `popover/assets/controllers/` | `assets/controllers/` |
| QrCode | `qr-code/templates/components/` | `templates/components/` |
| Tabs | `tabs/templates/components/` | `templates/components/` |
| Tabs | `tabs/assets/controllers/` | `assets/controllers/` |
| Accordion | `accordion/templates/components/` | `templates/components/` |
| Dialog | `dialog/templates/components/` | `templates/components/` |
| Dialog | `dialog/assets/controllers/` | `assets/controllers/` |
| Sheet | `sheet/templates/components/` | `templates/components/` |
| Switch | `switch/templates/components/` | `templates/components/` |
| Tooltip | `tooltip/templates/components/` | `templates/components/` |
| Tooltip | `tooltip/assets/controllers/` | `assets/controllers/` |
| ColorPicker | `color-picker/templates/components/` | `templates/components/` |
| ColorPicker | `color-picker/assets/controllers/` | `assets/controllers/` |
| DatePicker | `date-picker/templates/components/` | `templates/components/` |
| DatePicker | `date-picker/assets/controllers/` | `assets/controllers/` |
| CopyButton | `copy-button/templates/components/` | `templates/components/` |
| CopyButton | `copy-button/assets/controllers/` | `assets/controllers/` |
| Celebration | `celebration/templates/components/` | `templates/components/` |
| Celebration | `celebration/assets/controllers/` | `assets/controllers/` |
| SeasonalDecor | `seasonal-decor/templates/components/` | `templates/components/` |
| SeasonalDecor | `seasonal-decor/assets/controllers/` | `assets/controllers/` |
| Podium | `podium/templates/components/` | `templates/components/` |
| Podium | `podium/assets/controllers/` | `assets/controllers/` |
| ScratchCard | `scratch-card/templates/components/` | `templates/components/` |
| ScratchCard | `scratch-card/assets/controllers/` | `assets/controllers/` |
| AnimatedButton | `animated-button/templates/components/` | `templates/components/` |
| Stepper | `stepper/templates/components/` | `templates/components/` |
| ActivityCalendar | `activity-calendar/templates/components/` | `templates/components/` |
| Tree | `tree/templates/components/` | `templates/components/` |
| Tree | `tree/assets/controllers/` | `assets/controllers/` |
| Rating | `rating/templates/components/` | `templates/components/` |
| NumberInput | `number-input/templates/components/` | `templates/components/` |
| NumberInput | `number-input/assets/controllers/` | `assets/controllers/` |
| FileInput | `file-input/templates/components/` | `templates/components/` |
| FileInput | `file-input/assets/controllers/` | `assets/controllers/` |
| Tag | `tag/templates/components/` | `templates/components/` |
| Tag | `tag/assets/controllers/` | `assets/controllers/` |
| RelativeTime | `relative-time/templates/components/` | `templates/components/` |
| RelativeTime | `relative-time/assets/controllers/` | `assets/controllers/` |
| Link | `link/templates/components/` | `templates/components/` |
| Highlight | `highlight/templates/components/` | `templates/components/` |
| Highlight | `highlight/assets/controllers/` | `assets/controllers/` |
| Time | `time/templates/components/` | `templates/components/` |
| Time | `time/assets/controllers/` | `assets/controllers/` |
| ProgressRing | `progress-ring/templates/components/` | `templates/components/` |
| Sparkline | `sparkline/templates/components/` | `templates/components/` |
| BeforeAfter | `before-after/templates/components/` | `templates/components/` |
| BeforeAfter | `before-after/assets/controllers/` | `assets/controllers/` |
| ThemeSwitcher | `theme-switcher/templates/components/` | `templates/components/` |
| ThemeSwitcher | `theme-switcher/assets/controllers/` | `assets/controllers/` |
| Preview | `preview/templates/components/` | `templates/components/` |
| Preview | `preview/assets/controllers/` | `assets/controllers/` |
| Playground | `playground/templates/components/` | `templates/components/` |
| Playground | `playground/assets/controllers/` | `assets/controllers/` |
| StickyHeader | `sticky-header/templates/components/` | `templates/components/` |
| StickyHeader | `sticky-header/assets/controllers/` | `assets/controllers/` |
| Timeline | `timeline/templates/components/` | `templates/components/` |
| Pagination | `pagination/templates/components/` | `templates/components/` |
| Carousel | `carousel/templates/components/` | `templates/components/` |
| Carousel | `carousel/assets/controllers/` | `assets/controllers/` |
| Spinner | `spinner/templates/components/` | `templates/components/` |
| Skeleton | `skeleton/templates/components/` | `templates/components/` |
| Alert | `alert/templates/components/` | `templates/components/` |
| Avatar | `avatar/templates/components/` | `templates/components/` |
| Input | `input/templates/components/` | `templates/components/` |
| Label | `label/templates/components/` | `templates/components/` |
| Select | `select/templates/components/` | `templates/components/` |
| Separator | `separator/templates/components/` | `templates/components/` |
| Textarea | `textarea/templates/components/` | `templates/components/` |
| Checkbox | `checkbox/templates/components/` | `templates/components/` |
| Breadcrumb | `breadcrumb/templates/components/` | `templates/components/` |
| DropdownMenu | `dropdown-menu/templates/components/` | `templates/components/` |
| DropdownMenu | `dropdown-menu/assets/controllers/` | `assets/controllers/` |
| Table | `table/templates/components/` | `templates/components/` |
| AlertDialog | `alert-dialog/templates/components/` | `templates/components/` |
| AspectRatio | `aspect-ratio/templates/components/` | `templates/components/` |
| Collapsible | `collapsible/templates/components/` | `templates/components/` |
| Field | `field/templates/components/` | `templates/components/` |
| Item | `item/templates/components/` | `templates/components/` |
| Kbd | `kbd/templates/components/` | `templates/components/` |
| Progress | `progress/templates/components/` | `templates/components/` |
| RadioGroup | `radio-group/templates/components/` | `templates/components/` |
| ScrollArea | `scroll-area/templates/components/` | `templates/components/` |
| Toggle | `toggle/templates/components/` | `templates/components/` |
| ToggleGroup | `toggle-group/templates/components/` | `templates/components/` |
| LoginForm | `login-form/templates/components/` | `templates/components/` |
| SignupForm | `signup-form/templates/components/` | `templates/components/` |
| Chart | `chart/templates/components/` | `templates/components/` |

Then:

```sh
composer require symfony/ux-twig-component symfony/stimulus-bundle
```

The StimulusBundle registers every controller of `assets/controllers/` under its file name: the copied controller is
`animated-headline`, as the template names it. `AlertDialog` runs on the controller of `Dialog`, copied with it.
