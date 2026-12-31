# Testing

| Area | What is covered |
|---|---|
| The kit | The kit's manifest and icon, every directory a recipe or left out of the archive but `src/` and `tests/`, each recipe's manifest, type, name, README and copied files, the recipes it depends on, the controllers its templates name, every prop documented as the Toolkit asks |
| `Logo` | Through `Picture`: an image alone, a WebP source with its fallback linked home, AVIF then WebP by density, size and loading, the theme and the locale replaced in every URL, escaping, a refused URL left out, `alt` required |
| `AnimatedHeadline` | One word, one word with `loop` and no button, several with text around them, the pause button and its labels, the label and the separator, the level kept a heading, escaping |
| `Illustration` | The seed choosing, negative seeds, every candidate drawn without a seed, one URL, sizes, a caption, no candidate |
| `Image` and `Picture` | Lazy and asynchronous by default, `priority` and the choices that override it, unknown values falling back, the density and width maps, `sizes` after `auto,` while lazy, a decorative image leaving out `title` and `aria-*`, the caption and its `figure`, none for an empty caption, kept under a decorative image, the allowed attributes alone, escaping, `javascript:`, `vbscript:` and non-image `data:` URLs refused in every disguise, `data:image/` allowed, `src`, `alt`, `width` and `height` required; the sources in their order, by density, by width with art direction, sized automatically while lazy, a source of an unknown type or without candidates left out, the `Image` alone without sources; the layouts and the `sizes` they compute, each ratio, the fit and the crop, unknown values left out; art direction, the sources with a query first in their type order, a query or a size of the wrong shape |
| `Image` and `Picture` in 0.3 | The preload of the main image through WebLink, its attributes and its absence without `priority`, with `preload: false` or with a media query; the dark and still variants first, as URLs, maps or sources of their own types; the credit, the license and its link, the creation in the words of the vocabulary or of the site, from a code or an enum; an image of a listed host fetched without a referrer, one of another host refused, the page's own origin; `image_sources()` on the assets of AssetMapper |
| `Image` and `Picture` in 0.4 | `deferred` and `fetchpriority="low"`, `priority` winning; each placeholder's class, an unknown one painting nothing; a preview handed to its controller beside one of the page, only a tiny raster image inline in base 64 kept; the variant for forced colours first and never preloaded; the description in its disclosure before the caption, escaped, described by the image beside a description of the page, its identifier from that of the image or its own, a decorative image showing it without being described; `Gallery`, `Lightbox` and `Logo` carrying them; the warnings of `image_check()` in debug, none when turned off or without debug; the priority, layout, ratio, fit and crop of `Logo`, carried by `ComingSoon` with the size of its logo and the loading of its illustration |
| The images in 0.5 | A caption laid over its image, its figure's class, below by default and nothing laid without a caption; `Gallery` as a carousel, its list reached by the keyboard, the names of its markers and buttons, the position of its captions; `Hotspots`, each point a link placed by its classes to the nearest five per cent and by its data attributes, kept on the edge, a point without words, address or place or with a refused address left out, the picture's sources and preload, a refused image; `Hero`, its image the main one of the page, preloaded, covering, its sizes and sources, its heights and alignments, lazy below the fold, a refused image leaving the content; `Video`, its poster, sources and tracks, nothing fetched and no autoplay, a refused source, track or poster left out, its transcript described, nothing without a source; `Figure`, its images under one caption, credit, license and creation, its columns, the grid alone without them |
| `image_filters()`, `ux_image_props()`, `picture_props()` and `structured` | `ux_image_props()`: the sources of each type, a pinned type, a preset, the main image, the fit kept or left, the null provider, a missing width or height, an unknown option, the function without Symfony UX Image, and a `Picture`, an `Image` and a `Hero` rendered through Symfony UX Image itself without a `style` attribute; `image_filters()`: the sets of an image sorted by width, AVIF then WebP as sources, the fallback's choice, the width read from the last resizing filter or given, the size only when cropped exactly, an unknown set or an unreadable width, the function without LiipImagine, and a `Picture` rendered through LiipImagine itself; `picture_props()`: the first provider that supports the object, its options, the props kept, an object no provider supports; `structured`: the `ImageObject` before the figure or the picture, without a nonce, its address made absolute and read by `phil/url`, its sizes, license and creation, the graph of the page, nothing for a refused or inline image or unless asked, a caption unable to close the script |
| Frames, pixel art, view transitions and the strict pages | `frame`, each word a class, an unknown one left out, `token`; `pixelated`; `transition`, a class and `data-transition`, a name that is no CSS identifier or a keyword of `view-transition-name` left out; carried by `Picture`, `Gallery`, each image its own name, `Lightbox`, the frame and the name on the thumbnail, pixel art on both, and `Hotspots`, never a token; never a style. `RecipesPage`: each mode under the strict policy, its inline scripts that run given its nonce, data blocks and scripts with a source left out, a nonce for each page, the watcher, the stylesheet of the page |
| `Gallery` and `Lightbox` | The list named by its label, its figures, the lightbox of each image and their identifiers, the sizes of the grid, a refused image taking no place; the thumbnail in its button with the invokers, the dialog and its close button, the full image shown whole, the caption under both, the labels as props, a decorative image named by its caption, a refused image, `id` required |
| `image_origin()` and `image_sources()` | `ImageOrigin`: relative paths, inline images and the page's origin local, the hosts of the list and those under them external, every other host, credentials, an IP address, `localhost` unless allowed and every other scheme refused, a `srcset` cut at every space and comma, no host hiding behind a comma, and judged by its worst piece; `ImageSources`: the formats and densities of an image, a single file without descriptor, widths, the formats and fallbacks chosen, the size of the fallback, a path refused, no fallback |
| `AutosaveStatus` | The live region, the hidden notice, its buttons with their targets, actions and default labels; the labels as props, escaped; a `class` added |
| `ReactionButton` | Pressed or not, with an emoji or an image and its replacement text, the counter and its label, none at zero, plain text when it cannot be pressed, other attributes on the root |
| `ReactionPicker` | The disclosure, the hidden search, the groups, each button with its attributes and the text searched, the attributes outside the allowed ones left out, escaping, the labels as props |
| `ComingSoon` | The whole page, its landmarks, the content block; without landmarks nor illustration |
| `ThemeSwitcher`, `StickyHeader` and `Timeline` | The switcher hidden with the system checked, its labels, name and key as props, escaped; the script of the head, its unchanging text and the hash the documentation gives, its key escaped, its nonce; the header never rendered hidden nor inert, its values; the timeline, its dates by day or by moment in their format, a label instead, escaped |
| `Preview` | The title, its level and its escaping, the scheme of the scene, the code as text, folded or not, coloured where the filter is there, the frame with its handle and its buttons hidden, two examples sharing no identifier, what fails the rendering |
| `Playground` | A control for each prop with its current value, an unchecked box that still sends its value, the button without a script, the scene and the code in a `Preview`, no form without a control |
| The controller `animated-headline` | The next word, the timings fitted within the budget, one word revealed once then still, the default run played through once back to the first word within the budget, the server's current word, the loop and its pause/play button, hover and focus holding the word, `transitionend` and its fallback after the duration, the document hidden and shown again or hidden from the start, reduced motion on and off, resize, disconnect, nothing to drive; under Node's test runner |
| The recipes named after the Shadcn kit | Each one rendered whole: its elements, its classes, its roles and `aria` attributes, its Stimulus attributes, its variants and sizes, its parts, a tag or a colour refused, the texts as props |
| The manifests | Every template's props and blocks documented, no word written in a template, the names of components and controllers literal, as the Toolkit rewrites them for a subdirectory; a controller named by a template shipped by its recipe or one it depends on |
| The recipes of the kit of its own | `CopyButton`, `AnimatedButton`, `Stepper`, `ActivityCalendar`, `Tree`, `Rating`, `NumberInput`, `FileInput`, `Tag`, `ProgressRing`, `Sparkline`, `BeforeAfter`, `ColorPicker`, `DatePicker` and its range of two native fields: rendered whole, their props, limits and escaping |
| `Time` | Each style of the date and the time, the zone of the server moving both, the zone named or not, a date alone naming none, the values of `isLocal` and its translated label, `lang`, a moment null, empty, a string, a timestamp, unreadable, an unknown zone, escaping |
| `RelativeTime`, `Link`, `Highlight` and the filters | The moment written by ICU in its styles and its zone, nothing for a missing one; each variant of the link and its hidden words in the language of the page; the words marked whatever their case, accents and ligatures, whole or not, phrases, terms that read as a pattern, escaping, invalid bytes; the sign, the compact numbers, the sizes at the edge of each unit, the durations |
| `Button` | Each colour of the shared vocabulary and each look and size a class of the sheet, primary none, no `data-variant` nor `data-size`, an unknown variant, `destructive` and `default` among them, failing the rendering, a link and its `isButton`, a busy button with `aria-busy` and no class, the classes and the `data-slot` of the page, escaping |
| `Alert` | The alert and its parts by their `data-slot` and no class, each colour a tone, neutral and secondary none, an unknown variant failing, no role of its own, the role the page gives, attributes, escaping |
| `Pagination` | The navigation, its list, its links and the current page, the words of the catalog in English and in French, those of the page, an end without an address, escaping |
| The words of the catalogs | Each recipe that takes its words from `phil_ux_kit`, in English and in French, then with the words of the page in their place, escaped; the ends of a range of `DatePicker` in the language of its dates; each code of the ways an image is made; every message used by a template and every template that uses one requiring the translator |
| The manifests of the components | Every recipe has its `component.json`, which has every section, its props those of the template in their order, its variants among them, its controller and core copied, its classes in phil-ux, its messages used by the recipe and in both catalogs, which hold the same messages |
| The showcase | Off by default, without a service; the page of every recipe rendered, nothing open nor played, no identifier twice; the playground without a script, its unknown props and values ignored, no template compiled for a choice; the frame; the languages; the READMEs, the manifests and the translations read, a locale or a recipe that is a path refused |
| The recipes named after the Shadcn kit, on native elements | `AlertDialog` without a dismissal on the backdrop, `AspectRatio` refusing anything but a number or a quotient, `Collapsible`, `Field` and its errors, its parts tied to its control, to each native control and to the fields of `NumberInput`, `ColorPicker`, `FileInput`, `DatePicker` and its range, `Select` and the radio buttons of `RadioGroup`, `ErrorSummary` and its links, `Item`, `Kbd`, `Select` and its groups with no class nor controller, `Progress` kept within its bounds, `RadioGroup`, `ScrollArea` a region only when named, `Toggle` and `ToggleGroup` on checkboxes and radio buttons: rendered whole |
| The charts | `Chart`: the scale in plain steps from the smallest values to the largest, its decimals, a flat chart, bars sharing their band, a line broken at a missing value, a dot alone, the legend, the table shown or read by screen readers alone, the labels and series bounded |
| The blocks `LoginForm` and `SignupForm` | Rendered whole, alone and after a refused submission: the field names, the autocompletion, the error tied to the fields, the CSRF field, the links written only with their address and text, a password never written back |
| The controller `image-preview` | A tiny raster image inline alone kept, its blur drawn in an inline SVG at the ratio of the image, painted through the CSSOM and taken away at the load, the error or the disconnection, an image already loaded or failed left alone; under Node's test runner |
| `AspectRatio`, `Badge`, `Screenshots` and `ImageMigration` | `AspectRatio` and a coloured `Badge` without a `style` attribute: a common ratio as a class, any other in `data-ratio-width` and `data-ratio-height`, the colour in `data-color`; `Screenshots`, the shrinking to a scale of the CSS width, the threshold on each channel, a size off by more than a pixel, a row or a column off, the tolerance; `ImageMigration`, real templates made neutral, an image proposed or left with what stands in its way, a picture and its sources as Twig expressions, comments skipped, the proposals rendered by the recipes; `phil:ux-kit:migrate-images`, its report and `--write` |
| `ImageTextCheck` | The name of the file in all its forms, through `phil/url`, the generic words and the redundant starts in English and in French, a width or a height missing or of the wrong shape, each message |
| The controller `lightbox` | Left to the browser where it runs the invokers and `closedby`, opening and closing the dialog once where it does not, a click on the backdrop closing it and one on the image not; under Node's test runner |
| `Celebration` | Rendered whole: its values, its live region empty until it plays or holding the message, or the first of its messages, from the start with `autoplay`, the canvas in a `template`, every effect kept and an unknown one drawn as confetti, its messages a list of texts, its focus, its reaction, its shapes eight at most, its mascot and its vibration, the button of the sounds only when asked, what plays it before the message, its attributes kept, no style written; `celebrate()` and `celebration_messages()` |
| `CelebrationStream`, `CelebrationMessages` | The stream escaped, its message, its focus and its reaction left out when empty, an unknown effect written as confetti, the effects those of the controller; the words of the language of a locale, English for any other |
| The controller `celebration` | The duration kept within its bounds, the effects, the tokens, the message and the effect of an action or an event, the confetti and the bursts of fireworks spaced, their motion, opacity and drawing; the message said again, the canvas over the page through the CSSOM in the colours of the tokens, at the device pixel ratio, then removed with its bitmap; autoplay, reduced motion by the system, by an ancestor or turned on while it plays, one animation at a time, the tab hidden and shown again, disconnection, no template or no context; the choice of the person, the fatigue of the session counted in its storage or by the page, the budget of the device, the messages in turn, the focus, the Turbo Streams with and without Turbo, the colours read again with the theme, a click that bursts a balloon, the worker and its fallback, every effect saying the same words and drawing nothing under reduced motion; the wave lifting the children of its focus or of `main` apart in time, held and set down, nothing to lift; the drum roll saying its words when its roll ends; the reactions of a value, a param or an event; the rocket, the rainbow, the applause, the shapes and the mascot drawn; the images of the site decoded into bitmaps, autoplay waiting for them; the vibration only with `vibrate`; the sounds silent until the button turns them on, kept in the local storage, never before a gesture, and each sound made of its notes or its noise; under Node's test runner |
| `SeasonalDecor`, `Podium`, `ScratchCard` | Rendered whole: their values, their templates, their live regions empty, their buttons hidden until a controller shows them, every decor kept and nothing for an unknown one, the poppy fixed and sober without hunt or code, the names escaped, the first three alone on the podium, the examples of their READMEs, no style written; `seasonal_decor()` from the configuration and the layout of the README |
| `Festivities`, `SeasonalDecorExtension` | The default holidays on their first and last days and the days around, the time zone of the configuration, a sober holiday first then the order of the list, a holiday until another rule, the moment of the clock given or of the global clock without one, an unknown decor and an unreadable rule refused; none while the seasonal decor is off, a text read in the time zone of the configuration |
| The controllers `seasonal-decor`, `podium` and `scratch-card` | The pieces of each decor, their motion, their drawing and their fade, the canvas over the page through the CSSOM, the still picture where motion is reduced or on a sober day, the choice of the person, the closing remembered for the holiday, the eggs hidden, found and remembered, the secret code and what may still begin it, never from a field; the rise staggered, its states, the view, reduced motion; the cover, the cells scratched, the threshold, the fade, the focus and the message of the reveal; under Node's test runner |
| The effects and the painter | The pieces of each effect and their scale; the lasers rising from the bottom in thin lines, never filled, in waves half a second apart that fade in and swing at half a turn a second at most; the balloons and bubbles burst under a point, the coins bouncing, the trophy eased to its place, the spotlight dimming without blackening; the painter frame by frame, held, taken up, recoloured, ended with its bitmap freed, and the worker that listens to the page; under Node's test runner |
| The controller `time` and its core | The date and the time in a zone, a date alone moved across the date line, the long name of the zone, a language written with an underscore or unknown, the label taken as text, nothing written for an instant, a zone or a language it cannot read; the controller in the language of the page or its own, the server's words kept; under Node's test runner |
| The controllers `tree`, `date-picker`, `color-picker`, `copy-button`, `error-summary`, `number-input`, `file-input`, `tag`, `relative-time`, `before-after` | The keyboard and its mirror right to left, a range of two months, its start, its end swapped, its preview and the end kept after the start, what they write, the limits, the sieve of the files, the focus kept nearby, the timers, under Node's test runner |
| The cores | Every controller of the kit imports the core beside it, but the timers of `dropdown-menu-sub`; no core names Stimulus, the document, the window or a storage, nor imports anything but its neighbours, and no two have the same name; the decisions that were in the body of a controller, at their limits: an empty menu, no current item, right to left, a letter held with a modifier, the storage a browser refuses as soon as it is named, one file kept of several, the ends of a week and of a short month, a missing bound; the functions of `dialog` and `lightbox` the same; those of a list box and of a toolbar |
| The controllers `theme-switcher` and `sticky-header` | The stored scheme, a refused storage, the choice written on the root and announced, the system's taking it away, a choice of another tab followed for its own key; the height of the header on the root, followed while it changes, the header hidden past it while scrolling down and shown scrolling up or near the top, `inert` and `data-hidden` while hidden, never hidden while it holds the focus nor where motion is reduced, by the system or by an ancestor, all undone at the disconnection; under Node's test runner |
| The controller `preview` | The bounds, the arrows by one step or four, mirrored right to left, the drag that holds the pointer, the width that comes back when the page widens, the scheme written in the frame, a page of another site left alone |
| The controller `playground` | The address with the choices, the answers refused, the scene and the code put in place, a second choice that drops the first, each failure said with the scene as it was |
| The controllers `popover`, `tabs`, `dialog`, `tooltip`, `carousel`, `dropdown-menu`, `dropdown-menu-sub` | No place computed nor written by those the stylesheet places, the keys and their mirror right to left, what the browser does left to it, the state on the trigger and the panel, the focus, the delays, automatic play held and paused, reduced motion, the names of the slides, disconnection; for `dialog`, the invokers and `closedby` detected, left to the browser where it runs them and run by the controller where it does not; under Node's test runner, on the small DOM of `tests/js/fake.mjs` |

The components are rendered through TwigComponent by a kernel where each recipe's `templates/` is a path of Twig, as
`ux:install` would copy them. Installed on its own, where FrameworkBundle is a development requirement, the
functional suite is skipped.

## In a browser

`tests/Browser` drives every interactive recipe in a real Chrome with `symfony/panther`, against the stylesheet, in
clear, in dark and right to left: `Accordion`, `AnimatedHeadline`, `Carousel` and the names of its slides, `SkipLink`
first at the keyboard, shown with the focus, `Dialog`, `Sheet`, `DropdownMenu` and its
submenu, `Popover`, `Select` customizable and chosen by its first letter, `Tabs`, `Tooltip` and its arrow, `Switch`, `Tree`, `DatePicker` and its range chosen at
the keyboard across two months, `ColorPicker`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `BeforeAfter`,
`CopyButton`, `AlertDialog`, `Toggle`, `ToggleGroup`, `RadioGroup`, `ScrollArea`, the colours and dashes of the series
of a `Chart`, a `Picture` shrunk to a phone at its ratio and another choosing its crop by the width of the screen, an
`Image` kept square, covered and cropped, a `Gallery` whose columns follow its container, a `Lightbox` opened at its
thumbnail and closed by Escape and its button, a `Picture` following the colour scheme and the motion of the system,
emulated through the DevTools protocol, a scroll-driven animation and a view transition stopped under reduced motion,
and the recipes and blocks of the kit at the width of a phone. It checks what
only a browser does: the top layer of the popover API and of `dialog`, the place on screen, the focus, Escape and the
arrows, a click on the backdrop of a dialog and of an alert dialog. axe-core audits the images of the page, the gallery,
a lightbox open and the picture with its variants, against the rules of WCAG 2.2 A and AA, in each mode, the range of
`DatePicker` closed, open and halfway through a choice, and the picture with its variant for forced colours, its
placeholder and its description, the image with its preview and the deferred gallery, a lightbox of it open, and an
`ErrorSummary` over a field of each control `for` ties, whose links focus the first radio button of a group and the
select. The suite
checks that a deferred gallery keeps its figures off screen at their ratio and its focus ring whole, that a preview is
painted until its image arrives, and that a picture shows its variant where colours are forced. axe-core also audits
what 0.5 adds, in each mode: a caption over its image, a gallery laid out as a carousel, an image with its points, a
hero, a video with its captions and transcript, and a figure of several images. The suite checks that the caption lies
on the foot of its image, that the carousel is one row that snaps and scrolls at the arrows, its buttons named, that
each point stands at its place, the same right to left, and under the image on a phone, that the image of a hero covers
it, that a video fetches nothing before it is played, keeps its ratio on a phone and plays its file, and that a figure
lays its images in columns over its caption. The button of the demonstration plays a `Celebration`: its message is said,
its canvas comes over the whole page, hidden from screen readers and letting the pointer through, is drawn on, read
through a copy when a worker paints it, and goes; the DOM event `celebrate` plays it with its own message, `autoplay`
plays it at once and its removal frees the page for the next one, and nothing is drawn under reduced motion, emulated
through the DevTools protocol or asked by `data-motion="reduce"`, whatever the effect; axe-core audits it, waiting and playing, in each mode. axe-core audits
each colour and look of `Button`, a link, a busy, a pressed and an icon button, each `Alert` with and without a role,
`Time` written again in the reader's zone, and a `Pagination` on its first page, whose end without an address refuses
the focus, in each mode; the suite checks that an alert takes the role the page
gives and none of itself, that the alert and the primary button are dressed without a class of their own, each colour
its fill, and that a busy button keeps its focus and its name under its spinner. A last test checks that every part of
a page holding all the recipes is dressed by the sheet: a class, its element, a button, or its `data-slot`.

Every recipe has its place on the page, which a unit test checks, and axe-core audits each section of it in each mode,
as it is first shown; what opens is audited open by the test of its recipe. The contrast of every text is audited again
with each control under the pointer, pressed, then focused, the states forced through the DevTools protocol. Under
forced colours, dark on light and light on dark, the suite checks that what is pressed, current, checked, chosen or
selected takes the colours of a selection, that a gauge keeps an edge, a swatch, a legend and a calendar their colours,
and that the label of a busy button stays under its ring.

Each mode is also written under a strict Content Security Policy, the default policy of a site that sends nothing
inline: `default-src 'self'`, no `'unsafe-inline'` for scripts or styles, the inline scripts of the page itself, its
import map, allowed by a nonce of the page, `img-src 'self' data:`, `object-src 'none'`. The policy is the first element
of the head, in a `meta` element, since the page is served as static files; a watcher, `strict.js`, lists whatever the
browser refuses. Every test of the images and of the celebration runs under it too, and fails at the first refusal: the
previews painted through the CSSOM, the lightboxes, the carousel, the points, the hero, the video and its captions, the
canvas of the celebration. A test opens each strict page, finds nothing refused while every recipe renders, then writes
a `style` attribute and sees it refused. A badge of a colour of its own and an aspect ratio of any ratio hold there
too, without a `style` attribute: the suite measures the box and reads the colour. The suite also checks that the frames, the token, the
pixel art and the name of a view transition come from the sheet, a view transition moving the image under its name; that
the images print legibly, the medium emulated through the DevTools protocol: the carousel a grid printed whole, a figure
never cut and its caption kept with its veil, an image within the page, a deferred gallery rendered, the close button of
a lightbox and the canvas of a celebration left out; and that right to left, a caption reads from the right, a gallery
and a carousel start there, the button at the start of a carousel points to the right and the close button of a lightbox
sits in the top left corner. axe-core audits the frames, the token and the pixel art.

The suite is apart from `composer test`, in `phpunit.browser.dist.xml`, and runs at the end of a batch:

```sh
composer test:browser
```

It needs Chrome and the `chromedriver` of the system on the `PATH`, of the same major version as Chrome: `brew install
--cask chromedriver` on macOS, `apt install chromium-driver` on Debian.
`PANTHER_NO_HEADLESS=1` shows the window. `BrowserTestCase::open()` shows a page that moves, whatever the machine or
Panther says of `prefers-reduced-motion`; a test asks for the contrary with `emulate()`. Without a Chrome session, the
tests are skipped with the reason, and `composer test:browser`, which refuses a skipped test, fails. The page is written
under the temporary directory by `RecipesPage`, with the media files of `tests/Browser/resources/media`, a two-second
WebM clip and its WebVTT captions, the real `@hotwired/stimulus`, pinned with `axe-core` in
`tests/Browser/package.json` and its lock file and installed by the script: development dependencies of these tests,
which the kit does not publish.

## Visual tests

Each layout of the images is compared with a reference screenshot, kept in `tests/Browser/screenshots/`: an image
`fixed`, `constrained`, `full-width` and cropped to a ratio, a gallery in a grid, a figure of three columns, in flat
colours without text, in a box of a set width. `assertLooksLike()` takes the screenshot of the element, shrinks it to
half its width in CSS pixels, whatever the density of the screen, and counts the pixels whose red, green or blue moved
by more than 48: the test fails above 2 % of them, or when the size changed by more than a pixel. One row or column more
than the reference is let through. The references are a
few hundred bytes each. The comparison is `Screenshots`, in `src/Test/`, on GD: no other tool.

A missing reference is written from the run and the test marked incomplete, so that it is seen; after a deliberate
change of layout, write them again and review the images in the diff:

```sh
PHIL_UX_UPDATE_SCREENSHOTS=1 composer test:browser
```

On a mismatch, the screenshot seen is written under the temporary directory, in `phil-ux-screenshots/`, beside the
message. The references are taken on the Chrome of the suite; another engine, or Chrome on another system, may smooth
edges differently, which the tolerance absorbs, but not a change of fonts: the layouts compared hold no text.

## Benchmark

`tests/Benchmark/GalleryBench.php` measures, with phil/bench, the rendering through TwigComponent of a gallery of 100
images, each with a `srcset` of three widths: in a grid, each opening a lightbox, deferred, and with the AVIF and WebP
sources of `Picture`. The template is compiled before the measures.

```sh
composer bench -- packages/ux-kit-bundle/tests/Benchmark
```

## For another kit

`BrowserTestCase` and `RecipesPage` are published in `src/Test/`, under `Phil\UxKitBundle\Test`, for the kits whose
recipes run the controllers of this one. A suite extends the case and says where its page comes from:

```php
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;

final class InteractiveRecipesTest extends BrowserTestCase
{
    protected static function recipesPage(): RecipesPage
    {
        return new RecipesPage(
            new TestKernel('test', true),             // an application where the kit's recipes are installed
            TestKernel::KIT_DIR,                      // the kit, whose */assets/controllers are copied
            __DIR__.'/resources',                     // its app.js, page.html.twig, page.css and media/
            __DIR__.'/var/app.css',                   // its stylesheet
            sys_get_temp_dir().'/my-kit-browser',     // the web root written
            __DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js',
        );
    }
}
```

The suite pins its own `@hotwired/stimulus` and requires, for development, what the classes use: `phpunit/phpunit`,
`symfony/panther`, `php-webdriver/webdriver`, `symfony/http-kernel` and `twig/twig`, which `phil/ux-kit-bundle`
suggests. Each test then opens one of `modes()`, or of `strictModes()`, the same pages under the strict policy, where
`open()` and the end of the test fail on anything the browser refused, and drives the page with `open()`, `focus()`,
`press()`, `click()`, `clickBeside()`, a real click on the backdrop beside an element, `read()`, `perform()`,
`waitUntil()` and `waitForFocus()`. `emulate()` sets the media features of its next pages, as `forced-colors` or
`prefers-reduced-motion`, which is `no-preference` otherwise, and `command()` sends any command of the DevTools protocol.
Without a Chrome session, the tests are skipped with the reason: set `failOnSkipped="true"` in the configuration of the
suite, so that a run that checked nothing is not a success.
A suite that returns the directory of its references from `screenshots()` compares
parts of its page with `assertLooksLike()`; it then requires `ext-gd` for development.

## Without a browser

```sh
vendor/bin/phpunit packages/ux-kit-bundle/tests/Unit packages/ux-kit-bundle/tests/Functional
node --import ./tests/js/register.mjs --test tests/js     # from packages/ux-kit-bundle
```

The kit also passes the Toolkit's linter, `ux:toolkit:lint-kit`, run on a copy of the recipes alone, as the archive
holds them.
