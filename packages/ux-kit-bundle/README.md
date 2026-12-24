# phil/ux-kit-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ux-kit-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ux-kit-bundle)

**Accessible components for the Symfony UX Toolkit: Twig recipes styled with phil-ux, responsive images included,
installed with `ux:install --kit`.**

The kit is a directory of recipes laid out as the Symfony UX Toolkit expects, its `manifest.json` at the root. Each
recipe is a Twig component — and its Stimulus controller when it moves —, which `ux:install` copies into the
application, where it becomes the application's own code. The look comes from phil-ux, the stylesheet of
[`phil/ux-css`](https://github.com/parler-haut-interagir-librement/ux-css), on which every recipe depends; the recipes
bring only their Twig and their Stimulus.

The recipes that came from the Shadcn kit keep its names; their props follow the shared vocabularies of PHIL UX. It is
the only kit the PHIL bundles draw with.

## Status

| Recipe | Type | What it is | Status |
|---|---|---|---|
| [Logo](logo/README.md) | component | A `Picture` with its AVIF and WebP sources and its densities, its variants for forced colours, dark systems and reduced motion, swapped by theme or locale, linked home; `alt` required | Implemented and tested |
| [AnimatedHeadline](animated-headline/README.md) | component | A headline whose words are revealed through a clip, played through once, or cycled with a pause button; still under reduced motion; read whole by screen readers | Implemented and tested |
| [Illustration](illustration/README.md) | component | A figure showing one picture chosen among candidates on the server, by a seedable random | Implemented and tested |
| [Image](image/README.md) | component | An image of the content, `Image` or `Picture` with its AVIF and WebP sources, by density or by width, under the prop names of Symfony UX Image: the main image preloaded through WebLink, `fetchpriority="low"` for one far below, a placeholder colour of the tokens, an optional blurred preview, variants for forced colours, dark systems and reduced motion, a long description, credit, license and creation, a caption laid over the image on a veil, the images of other hosts refused unless listed, `image_sources()` on AssetMapper, `image_filters()` on LiipImagine, `ux_image_props()` on Symfony UX Image, `picture_props()` from a provider, an `ImageObject` in JSON-LD, warnings in development for a text alternative left wrong, frames, tokens and pixel art drawn from the tokens, a name for view transitions, legible on paper and right to left, compared with reference screenshots, and a command that proposes them in place of hand-written images; no inline style, working under a strict Content Security Policy | Implemented and tested |
| [Gallery](gallery/README.md) | component | A list of figures in a grid that follows its container, each image opened in a `Lightbox` when asked; a long gallery rendered as it comes near, with `content-visibility`; or a carousel that scrolls and snaps without a script, its markers and buttons drawn by the browser where it can | Implemented and tested |
| [Lightbox](lightbox/README.md) | component | An image enlarged in a native modal `dialog`, opened by the invokers of HTML, the `lightbox` controller standing in where the browser does not run them | Implemented and tested |
| [Hotspots](hotspots/README.md) | component | An image with points of interest, a list of links over it, each placed by classes and a typed `attr()`, never an inline style; a list under the image on a phone | Implemented and tested |
| [Hero](hero/README.md) | component | An image across the whole box that stays a real image, the main one of the page by default, and the words of the page over it on a veil | Implemented and tested |
| [Video](video/README.md) | component | A video with the controls of the browser that never plays on its own: nothing fetched before it is played, its poster, captions and transcript | Implemented and tested |
| [Figure](figure/README.md) | component | Several images in a grid under one caption, credit and license | Implemented and tested |
| [AutosaveStatus](autosave-status/README.md) | component | The live region and the notice of a form's draft, for the autosave controller of `phil/forms-autosave-bundle` | Implemented and tested |
| [ReactionButton](reaction-button/README.md) | component | One reaction of `phil/reactions-bundle`: a button that says it is pressed, or plain text; a target wide and tall enough for a finger | Implemented and tested |
| [ReactionPicker](reaction-picker/README.md) | component | The other reactions of `phil/reactions-bundle`: a disclosure of plain buttons, for the picker controller of the bundle | Implemented and tested |
| [ComingSoon](coming-soon/README.md) | block | A full-height split page: logo, eyebrow, animated headline, paragraphs, illustration; stacked on small screens | Implemented and tested |
| [Badge](badge/README.md) | component | A short label: a tag, a status, a count. | Implemented and tested |
| [Button](button/README.md) | component | A button, or a link that looks like one with `as="a"`. | Implemented and tested |
| [ButtonGroup](button-group/README.md) | component | Buttons that belong together, joined: a view switcher, the previous and next periods. | Implemented and tested |
| [Card](card/README.md) | component | A card: its picture, a header, its content and a footer. | Implemented and tested |
| [Empty](empty/README.md) | component | What a list shows when it has nothing: a picture, a title, a sentence, and what to do. | Implemented and tested |
| [Popover](popover/README.md) | component | A panel opened by a button, on the HTML popover API: it opens and closes, Escape and a click outside close it, without JavaScript; the stylesheet places it against its button. | Implemented and tested |
| [QrCode](qr-code/README.md) | component | A QR code in a figure, with what it holds written beside it, a link for a web address, drawn on the server by `phil/qr-code-bundle`. | Implemented and tested |
| [Tabs](tabs/README.md) | component | Tabs over panels. Without JavaScript every panel shows; with it, one at a time, the arrows, Home and End moving between the tabs. | Implemented and tested |
| [Accordion](accordion/README.md) | component | Sections that open and close, on `details` and `summary`, with no script: the browser keeps one open at a time through the `name` its items share. | Implemented and tested |
| [Dialog](dialog/README.md) | component | A modal window, on the native `dialog` element and its invokers: the browser makes the page inert, keeps the focus inside, closes it on Escape and gives the focus back. | Implemented and tested |
| [Sheet](sheet/README.md) | component | A panel sliding from an edge of the screen: a `Dialog` that keeps to one side, with the same controller. | Implemented and tested |
| [Switch](switch/README.md) | component | An on and off control: a checkbox with the role `switch`, which the browser checks and submits without JavaScript. | Implemented and tested |
| [Tooltip](tooltip/README.md) | component | A short description of a control, shown on hover and focus: it can be hovered, stays until left, and Escape dismisses it (WCAG 1.4.13). | Implemented and tested |
| [Pagination](pagination/README.md) | component | The links between the pages of a list. | Implemented and tested |
| [Carousel](carousel/README.md) | component | Slides in a row, on native scroll snapping: they scroll by touch, trackpad and keyboard without JavaScript; the controller adds the buttons, the arrows and, on request, the automatic play. `::scroll-button()` being in one engine alone, the buttons do not rely on it. | Implemented and tested |
| [Spinner](spinner/README.md) | component | What shows while something loads; phil-ux stills it under `prefers-reduced-motion`. | Implemented and tested |
| [Skeleton](skeleton/README.md) | component | A placeholder for content on its way, hidden from screen readers; phil-ux stills it under `prefers-reduced-motion`. | Implemented and tested |
| [SkipLink](skip-link/README.md) | component | A link past the blocks repeated on every page, hidden until the keyboard reaches it (WCAG 2.4.1). | Implemented and tested |
| [Alert](alert/README.md) | component | A message that stands out: an error, a confirmation. | Implemented and tested |
| [Avatar](avatar/README.md) | component | The picture of a person, over the initials that show when it is missing or broken, without script. | Implemented and tested |
| [Input](input/README.md) | component | A text field; any attribute reaches the element. | Implemented and tested |
| [Label](label/README.md) | component | The name of a form control. | Implemented and tested |
| [Select](select/README.md) | component | The `select` element of the browser, customizable under `appearance: base-select`, with no JavaScript. | Implemented and tested |
| [Separator](separator/README.md) | component | A line between two parts of a page. | Implemented and tested |
| [Textarea](textarea/README.md) | component | A field of several lines. | Implemented and tested |
| [Checkbox](checkbox/README.md) | component | A checkbox, drawn by phil-ux. | Implemented and tested |
| [Breadcrumb](breadcrumb/README.md) | component | Where the page sits in the site. | Implemented and tested |
| [DropdownMenu](dropdown-menu/README.md) | component | A menu of actions opened by a button, on the popover API: Escape and a click outside close it and the focus goes back to the button. | Implemented and tested |
| [Table](table/README.md) | component | A table of data, which scrolls sideways inside its own box on a small screen. | Implemented and tested |
| [AlertDialog](alert-dialog/README.md) | component | A question in a modal window: Escape dismisses it, a click outside does not, the focus starts on the harmless answer. | Implemented and tested |
| [AspectRatio](aspect-ratio/README.md) | component | A box kept to a ratio, its picture or video covering it. | Implemented and tested |
| [Collapsible](collapsible/README.md) | component | A part of the page that opens and closes, on `details` and `summary`, without JavaScript. | Implemented and tested |
| [Field](field/README.md) | component | A form field — label, control, help, errors — and sets of fields under a legend; with `for`, its parts tied to its control by `aria-describedby`. | Implemented and tested |
| [ErrorSummary](error-summary/README.md) | component | The errors of a form gathered above it, each a link to its control, focused once shown. | Implemented and tested |
| [Item](item/README.md) | component | One entry of a list: its media, its title and description, its actions. | Implemented and tested |
| [Kbd](kbd/README.md) | component | A key of the keyboard, or the keys of a shortcut, on `kbd`. | Implemented and tested |
| [Progress](progress/README.md) | component | The progress of a task, on the native `progress` element. | Implemented and tested |
| [RadioGroup](radio-group/README.md) | component | Radio buttons sharing a name, which the browser moves between with the arrows. | Implemented and tested |
| [ScrollArea](scroll-area/README.md) | component | A box whose content scrolls inside it, a region the keyboard reaches when named. | Implemented and tested |
| [Toggle](toggle/README.md) | component | A button that stays pressed, on a checkbox inside its label, without JavaScript. | Implemented and tested |
| [ToggleGroup](toggle-group/README.md) | component | Toggles that belong together, on radio buttons or checkboxes, without JavaScript. | Implemented and tested |
| [LoginForm](login-form/README.md) | block | A sign-in form in a card, for the form login of Symfony Security. | Implemented and tested |
| [SignupForm](signup-form/README.md) | block | A sign-up form in a card, each field naming its errors, a password never written back. | Implemented and tested |
| [ColorPicker](color-picker/README.md) | component | The colour well of the browser, its hexadecimal value and swatches to choose from. The well is the field: it works alone without a script. | Implemented and tested |
| [DatePicker](date-picker/README.md) | component | The date field of the browser, which works alone, and a button opening a month on a grid, in a popover. | Implemented and tested |
| [CopyButton](copy-button/README.md) | component | A button that copies a text, given or read from another element, and says so. | Implemented and tested |
| [Celebration](celebration/README.md) | component | A message said in a live region, and an effect drawn over the page on a canvas for a few seconds, in the colours of the theme: confetti, fireworks, a laser show, balloons, a wave through the page, a drum roll, a rain of reactions, the shapes and the mascot of the site and eleven more; the message alone where motion is reduced or the person chose none, fewer pieces when discreet or tired; sounds made on the device once the person turns them on, a vibration with `vibrate`. Played at once, on an event, by a button or by a Turbo Stream that `celebrate()` writes. | Implemented and tested |
| [SeasonalDecor](seasonal-decor/README.md) | component | A decor for the holidays, chosen by the site and off by default: snow, hearts, bats, falling leaves or lanterns drawn over the page for a few seconds, a still picture where motion is reduced, a fixed poppy for a day of remembrance, an egg hunt by mouse or keyboard and a secret code; closed for the rest of the holiday by its button. The holiday of the day comes from `seasonal_decor()`, on the rules of phil/almanac. | Implemented and tested |
| [Podium](podium/README.md) | component | The first three of a ranking on their steps, rising one after the other, the winner last, then said; in their order for screen readers, standing from the start where motion is reduced. | Implemented and tested |
| [ScratchCard](scratch-card/README.md) | component | A prize decided by the server under a cover scratched away by a mouse, a finger or a pen, or revealed at once by its button; then said, and celebrated. | Implemented and tested |
| [AnimatedButton](animated-button/README.md) | component | A button, or a link when it has an address, that moves under the pointer and the focus: a light sweeping across it, a lift or its arrow pushed forward. Pure CSS. | Implemented and tested |
| [Stepper](stepper/README.md) | component | The steps of a process, the finished ones marked, the current one announced, reading downwards on a phone. | Implemented and tested |
| [ActivityCalendar](activity-calendar/README.md) | component | Activity over time: a cell per day, each read through its label, the colour never standing alone. Wider than the screen, it scrolls by itself and takes the focus to do so. | Implemented and tested |
| [Tree](tree/README.md) | component | A tree of items, on the WAI-ARIA pattern. | Implemented and tested |
| [Rating](rating/README.md) | component | A note out of a number of stars: radio buttons with a name, a single image without one, in half stars. | Implemented and tested |
| [NumberInput](number-input/README.md) | component | A number field with a button on each side. | Implemented and tested |
| [FileInput](file-input/README.md) | component | A file field that also takes a drop, listing what it holds with the size of each. | Implemented and tested |
| [Tag](tag/README.md) | component | A short label, which a button can take away. | Implemented and tested |
| [RelativeTime](relative-time/README.md) | component | A moment written whole by the server, then by a script as the time from now, which it keeps right. | Implemented and tested |
| [Link](link/README.md) | component | A link that says in words that it opens a new window, or that its page is still to be written. | Implemented and tested |
| [Highlight](highlight/README.md) | component | The words searched for, marked in a text whatever their case and their accents. | Implemented and tested |
| [Time](time/README.md) | component | A date, a time or both, written whole by the server in the language of the page, in a `time` machines read; with `isLocal`, written again in the reader's zone and said to be theirs. | Implemented and tested |
| [ProgressRing](progress-ring/README.md) | component | Progress as a ring, with the percentage in its centre. Pure CSS and SVG. | Implemented and tested |
| [Sparkline](sparkline/README.md) | component | A small line of values, drawn by the server. | Implemented and tested |
| [BeforeAfter](before-after/README.md) | component | Two pictures one above the other, the first cut where a slider says. | Implemented and tested |
| [Chart](chart/README.md) | component | A chart drawn by the server in SVG, bars or lines, with the table of its values. | Implemented and tested |
| [ThemeSwitcher](theme-switcher/README.md) | component | The choice of the colour scheme, light, dark or the system's, kept in the browser and written on the page before it is first painted. | Implemented and tested |
| [Preview](preview/README.md) | component | An example of a component: its scene, light or dark apart from the page, its code to copy, or a page of the site in a frame the reader resizes. | Implemented and tested |
| [Playground](playground/README.md) | component | An example whose props the reader changes, rendered again by the server at each choice, by a button without a script. | Implemented and tested |
| [StickyHeader](sticky-header/README.md) | component | The header of the page, kept at the top of the screen, anchors stopping below it; it may slide away while the reader scrolls down, inert while hidden. | Implemented and tested |
| [Timeline](timeline/README.md) | component | Dated entries down a line, each with its marker, its date and its content. | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | `ux:install` from the public repository, the files to copy until then, the stylesheet. |
| [Recipes](doc/recipes.md) | Each recipe, its props, blocks and controller. |
| [Images](doc/images.md) | Choosing `layout` and `sizes`, the checklist of the largest contentful paint, and `phil:ux-kit:migrate-images`, which moves hand-written images to the recipes. |
| [The showcase](doc/showcase.md) | The pages of the recipes, off by default: examples, variants, playground, props and files. |
| [A coming soon page](doc/coming-soon.md) | A whole page built from the `ComingSoon` block. |
| [Extension points](doc/extension-points.md) | What an application changes, and how. |
| [Pitfalls](doc/pitfalls.md) | What component kits often get wrong, and the rules of this one, untrusted HTML included. |
| [Testing](doc/testing.md) | How the kit is tested. |
| [Reference](doc/reference.md) | Every file of the kit. |

## Quick start

```sh
php bin/console ux:install coming-soon --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

```twig
<twig:ComingSoon
    logoSrc="{{ asset('images/logo.svg') }}"
    logoAlt="Studio"
    eyebrow="{{ 'coming_soon'|trans }}"
    words="Studio"
    :paragraphs="['site.info'|trans]"
    :illustrations="[asset('images/main.png')]"
    illustrationAlt=""
/>
```

## Requirements

Symfony UX Twig Component 3.9 or later; Symfony UX Toolkit 3.9.1 or later to install the recipes; the StimulusBundle for
the recipes that move and the blurred preview of `Image`; `twig/extra-bundle`, `twig/html-extra`, `symfony/web-link` and
the bundle of this package for `Image`, which lists the hosts whose images a page may show; `phil/qr-code-bundle` for
`QrCode`; `twig/intl-extra` and the `intl` extension of PHP for `Time` and `RelativeTime`; the Translation component and
the bundle of this package, registered, for the recipes whose words come from its `phil_ux_kit` catalogs:
`AnimatedHeadline`, `AutosaveStatus`, `Breadcrumb`, `Carousel`, `Celebration`, `ColorPicker`, `CopyButton`,
`DatePicker`, `Dialog`, `FileInput`, `Gallery`, `Image`, `Lightbox`, `Link`, `NumberInput`, `Pagination`, `Picture`,
`Playground`, `Podium`, `Preview`, `Rating`, `ReactionPicker`, `ScratchCard`, `SeasonalDecor`, `Sheet`, `SkipLink`,
`Spinner`, `Tag`, `ThemeSwitcher`, `Time` and `Video`; the phil-ux stylesheet of `phil/ux-css`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
