# Recipes

Each recipe has its own README, with examples, in its directory; this page gathers their props. Every component takes
other attributes too, written on its root element, a `class` added to its own. The `component.json` beside each README
gives the rest: variants, accessibility, states, edge cases, tests and known issues.

## Logo

`<twig:Logo>`: a `span`, or an `a` with `href`, of class `isLogo`, holding a `Picture` of the `image` recipe, on which
it depends.

| Prop | Default | |
|---|---|---|
| `src` | required | The image where neither AVIF nor WebP is read, PNG or SVG |
| `alt` | required | The name the logo writes; empty only when the name is written next to it |
| `webp` | `null` | A WebP source, a URL or a map of densities, offered after the AVIF one |
| `avif` | `null` | An AVIF source, a URL or a map of densities, offered first |
| `srcset` | `null` | The densities of the fallback, as HTML writes them or a map |
| `dark` | `null` | The logo of a dark system, a URL or a map of densities, offered where `prefers-color-scheme` is dark |
| `still` | `null` | The still logo of an animated one, a URL or a map of densities, offered where motion is reduced |
| `forced` | `null` | The logo drawn for forced colours, a URL or a map of densities, offered first where `forced-colors` is active |
| `priority` | `false` | The main image of the page, preloaded through WebLink and fetched first, as for `Picture` |
| `layout`, `aspect`, `fit`, `position` | `null` | The image's layout, ratio, fit and crop, as for `Image` |
| `theme` | `null` | Replaces `{theme}` in every URL |
| `locale` | `null` | Replaces `{locale}` in every URL |
| `href` | `null` | A link around the logo |
| `width`, `height` | `null` | The image's size, to reserve its space |
| `loading` | `eager` | `eager` above the fold, `lazy` below |

The `img` takes the height of `isLogo`; a refused URL is left out as in `Picture`.

## AnimatedHeadline

`<twig:AnimatedHeadline>`: a heading of class `isHeadline`, controller `animated-headline`.

| Prop | Default | |
|---|---|---|
| `words` | required | The word, or the list of words to play through |
| `text` | `null` | Static text before the words |
| `suffix` | `null` | Static text after the words |
| `level` | `1` | The heading's level, kept between 1 and 6 |
| `label` | `null` | What screen readers read instead of the text, the words and the suffix |
| `separator` | `', '` | What joins the words in what screen readers read |
| `pause` | `2500` | Milliseconds a word rests |
| `duration` | `600` | Milliseconds the clip takes to close, as many to open |
| `loop` | `false` | Whether several words keep cycling, with a pause/play button, instead of playing through once |
| `pauseLabel` | `null` | The button's text while the words cycle; `animated_headline.pause` when null |
| `playLabel` | `null` | The button's text once paused; `animated_headline.play` when null |

With `loop` and more than one word, the heading holds, after the words, a `<button type="button">` of class
`isRevealToggle`, `hidden` until the controller shows it, and is named through `aria-labelledby` by its visually
hidden copy alone. Without `loop`, or with one word, there is no button and `loop-value` is `false`.

The controller `animated-headline`:

| Kind | Name | |
|---|---|---|
| Value | `pause`, `duration`, `loop`, `pauseLabel`, `playLabel` | From the props |
| Target | `reveal` | The clip around the stacked words |
| Target | `word` | Each word, in order |
| Target | `toggle` | The pause/play button |
| Action | `toggle` | Pauses the cycle, or plays it again |

It adds `isRevealing` to the clip, sets `--phil-reveal-size` to close it to its caret then open it on the next word,
moves `isCurrent`, and adds `isPulsing` while a word rests. One word is opened once, then the controller lets go: the
clip is back to its natural width. Several words are played through once, back to the word marked `isCurrent` by the
server; `timing()` shortens the rest and the moves so that the run, entrance included, ends within `BUDGET`
(4800 ms), under the five seconds of WCAG 2.2.2. With `loop`, the timings are kept, the words cycle, and the button
is shown, its text switched between the two labels.

The cycle holds, the current word fully open, while the headline is hovered (`mouseenter`, `mouseleave`), holds the
focus (`focusin`, `focusout` leaving it), is paused by the button, or the document is hidden (`visibilitychange`);
it goes on once nothing holds it, and pressing play lets go of the pointer and the focus at once. Each move ends on
the clip's `transitionend`, or after `duration` when the event never fires. It does nothing under
`prefers-reduced-motion`, stops when the reader turns the preference on, starts when it is turned off, measures the
word again on resize, and removes its listeners and its timer on disconnect.

## Illustration

`<twig:Illustration>`: a `figure` holding a `picture` when the chosen candidate has a WebP source, an `img` otherwise.

| Prop | Default | |
|---|---|---|
| `candidates` | required | A URL, or a list of URLs and maps of `src`, `webp`, `alt`, `width`, `height` |
| `alt` | required | The text alternative of a candidate that has none; empty for a decorative picture |
| `seed` | `null` | The candidate is the seed modulo their number; `null` draws one at random |
| `caption` | `null` | A `figcaption` |
| `loading` | `lazy` | `lazy` below the fold, `eager` above |
| `sizes` | `null` | The `sizes` of a responsive source |

No candidate renders nothing.

## Image

The `image` recipe holds two components, under the prop names of Symfony UX Image, and the Stimulus controller
`image-preview`, which paints a blurred preview only when one is given; no inline style. It calls `image_origin()` and
`image_check()` of the bundle of `phil/ux-kit-bundle` and `preload()` of Symfony WebLink, and needs both packages and
the StimulusBundle.

`<twig:Image>`: an `img` in a `figure` with its `caption`, its credit, its license, its creation and
its description.

| Prop | Default | |
|---|---|---|
| `src` | required | The URL of the image |
| `alt` | required | What the image shows; empty for a decorative image |
| `width`, `height` | required | The image's size: its space is reserved at its ratio before it loads |
| `srcset` | `null` | The candidates as HTML writes them, or a map of densities (`2x`), or of widths with `sizes` (`480w`), to URLs |
| `sizes` | `null` | Written with a `srcset`, after `auto,` while the image loads lazily; computed from the layout when null |
| `layout` | `null` | `fixed`, at its width (maps read as densities); `constrained`, never wider than its width, `sizes` `(min-width: <width>px) <width>px, 100vw`; `full-width`, across its container, `sizes` `100vw`; none: the image shrinks with its container, `sizes` as given |
| `aspect` | `null` | The ratio of its box: `16/9`, `4/3`, `3/2`, `1/1`, `21/9`, `3/4`, `2/3`, `9/16`, or `custom`, read from `--phil-image-ratio`, which a class of the site sets |
| `fit` | `null` | `cover`, the default with a ratio, or `contain` |
| `position` | `null` | Where it is cropped: `center`, `top`, `bottom`, `left` or `right` |
| `priority` | `false` | The main image above the fold: `loading="eager"`, `fetchpriority="high"`, no `decoding`, preloaded |
| `preload` | `null` | Whether the image is preloaded through Symfony WebLink, in a `Link` header; with `priority` when null |
| `loading` | `null` | `lazy` or `eager`, overriding `priority`; `lazy` when null without `priority` |
| `decoding` | `null` | `async`, `sync` or `auto`, overriding `priority`; `async` when null without `priority` |
| `caption` | `null` | A `figcaption`, escaped: the image is then in a `figure`, decorative or not |
| `captionPosition` | `'below'` | `below` the image, or `overlay`, over its foot on a veil dark enough for light text, the `figure` of class `hasOverlayCaption` |
| `credit` | `null` | Who made the image, as the site writes it, in a `small` under the caption |
| `license`, `licenseHref` | `null` | The name of the license, in a `small`, linked to its address with `rel="license"` |
| `creation` | `null` | A code of the IPTC Digital Source Type vocabulary, or an enum whose value is one, said in a `small` marked `data-digital-source-type` |
| `creationLabel` | `null` | The words that say the creation; `image.creation.` and the code when null, the vocabulary's name |
| `deferred` | `false` | An image far below the fold, fetched after the others: `fetchpriority="low"`; `priority` wins over it |
| `placeholder` | `null` | The colour of its box while it loads, a quiet tone of the tokens: `neutral`, `brand`, `red`, `green`, `amber`, `blue`, `violet` (`hasPlaceholderBlue`…), or `custom`, read from `--phil-image-placeholder` (`hasPlaceholder`) |
| `preview` | `null` | A tiny version of the image, inline in base 64 (PNG, JPEG, GIF, WebP or AVIF), painted blurred behind it while it loads by the `image-preview` controller (`hasPreview`); any other value left out |
| `description` | `null` | A long description, escaped, in a `details` after the image, its text the image is described by through `aria-describedby` |
| `descriptionLabel` | `null` | The words of the description's `summary`; `image.description` when null |
| `frame` | `null` | A frame of the tokens, words separated by spaces: `rounded` (`hasRounded`), `framed` (`hasFramed`), `raised` (`hasRaised`), or `token` (`hasToken`), a square disc in a ring for a pawn or an avatar; an unknown word left out |
| `pixelated` | `false` | Pixel art, enlarged without blurring its pixels (`hasPixelated`) |
| `transition` | `null` | Its name in a view transition, a CSS identifier unique in the page, written in `data-transition` with `hasTransition`, which phil-ux reads into `view-transition-name`; any other value, `none`, `auto` or `match-element` left out |

`<twig:Picture>`: a `picture` whose `source` elements, in the order given, precede an `Image` holding the fallback;
the `Image` alone when no source is left; in a `figure` with its `caption`.

| Prop | Default | |
|---|---|---|
| The props of `Image` | | Carried by the fallback `img`; `sizes` also serves the sources that have none |
| `sources` | `[]` | Each `{type, srcset, sizes, media, width, height}`: `type` an `image/*` type or left out, `srcset` as for `Image`, `media` and the size of its crop for art direction |
| `dark` | `null` | Offered where `prefers-color-scheme` is dark: candidates as for `srcset`, or sources `{type, srcset}` |
| `still` | `null` | Offered where `prefers-reduced-motion` is reduce, first: candidates as for `srcset`, or sources `{type, srcset}` |
| `forced` | `null` | Offered where `forced-colors` is active, before every other source: candidates as for `srcset`, or sources `{type, srcset}` |

The sources are written in this order: the variant for forced colours, the still image, the dark variant, then those
with a `media` query, in the order of their first query, then those without; within each group, AVIF, then WebP, then
the other types, then the sources without a type. A `media` holding `<`, `>`, `{`, `}` or `;` leaves its source out; a
`width` or `height` that is not a positive integer is left out. The layout, the ratio, the fit, the crop, the
placeholder, the preview, the frame, the pixel art and the view transition are classes of phil-ux on the `img`
(`hasLayoutFixed`, `hasLayoutFullWidth`, `hasRatio16x9`…, `hasFitCover`, `hasPositionTop`…, `hasPlaceholderBlue`…,
`hasPreview`, `hasRounded`…, `hasPixelated`, `hasTransition`), never an inline style: the recipe works under a strict
Content Security Policy, which the browser suite applies.

The other attributes go to the `img`, not to a root, and only `id`, `class` (added to those of the recipe), `lang`,
`title`, `crossorigin`, `referrerpolicy`, `itemprop`, `draggable`, `data-*` and `aria-*`, written with `html_attr()` of
`twig/html-extra`; a decorative image also leaves out `lang`, `title` and `aria-*`, of no use without a name. A value of
`loading` or `decoding` outside the listed ones falls back to the default. A `javascript:`, `vbscript:` or `data:` URL
other than `data:image/` is refused, in whatever case, after spaces or control characters, or cut by tabs and line
breaks: a refused `src` renders nothing, a refused `srcset` is left out whole, as is a source holding a refused URL,
without candidates, or of a type other than `image/*`.

`lang` says the language of the texts given with the image, when it is not that of the page: it reaches the `img`, the
caption, the credit, the license and the description, not the words of the catalogs.

An address of another host is refused unless `phil_ux_kit.image.hosts` lists its host, read by `phil/url`: a relative
path, a `data:image/` one and the page's own origin are the page's. An image of a listed host is fetched with
`referrerpolicy="no-referrer"` unless the page gives another policy. With `priority`, `Image` preloads its `src` with its
`srcset` and `sizes`; `Picture` preloads its first source with its `type`, and nothing when a source has a `media`
query, the variants included. While the kernel is in debug, or with `phil_ux_kit.image.check`, `image_check()` logs a
warning for a text alternative that is the name of the file, a word that only says it is an image or starts by saying
so, and for a missing width or height.

`image_sources('images/logo')` reads the files of an image among the assets of AssetMapper, `logo.avif`,
`logo@2x.avif`, `logo.webp`, `logo.png`…, and gives the `src`, `srcset`, `sources`, `width` and `height` of a
`Picture`; its options are `densities`, `widths`, `formats` and `fallbacks`. `image_filters('uploads/hall.jpg',
['hall_480', 'hall_960'])` gives the same props from the filter sets of LiipImagine, when it is installed, each set a
candidate of its width, those of AVIF and WebP the sources. `ux_image_props('uploads/hall.jpg', {width: 960, height:
640})` gives them from the engine of Symfony UX Image, its provider, presets, quality and formats, without the `style`
attribute of its own components. `picture_props(object)` asks them of the first service
implementing `PicturePropsProvider` that supports the object, keeping only those that describe the image.

`structured` describes the image as a schema.org `ImageObject` through `phil/structured-data`, when it is installed:
its absolute address, size, caption, credit, license address and creation, in the graph of the page that a
`NodeCollector` gathers, or in a JSON-LD script of its own before it, without a nonce.

The props keep the names and the meaning of Symfony UX Image, lazy loading by default included, so that a page can
move from one to the other by changing the tag; the recipe transforms no image.

## Gallery

`<twig:Gallery>`: a `div` of class `isGallery` holding a `ul` named by `label`, each image a `Picture` in its `li`, or
a `Lightbox`; nothing without an image.

| Prop | Default | |
|---|---|---|
| `label` | required | The name of the list for screen readers |
| `images` | `[]` | Each with the props of a `Picture`, `src`, `alt`, `width`, `height` required, its `transition`, and `full` for its lightbox |
| `aspect`, `fit` | `null` | The ratio and the fit of every image |
| `sizes` | `null` | The width of a column, for the candidates of widths |
| `lightbox` | `false` | Whether each image opens in a `Lightbox` |
| `id` | `null` | The identifier of the gallery, from which those of its lightboxes are made; `gallery` when null |
| `openLabel`, `closeLabel` | `null` | The words of each lightbox's buttons; none for the first, `lightbox.close` for the second when null |
| `deferred` | `false` | A long gallery: its figures off screen skipped with `content-visibility: auto` (`isDeferred`), each `li` sized by its `data-width` and `data-height`, its images fetched last |
| `placeholder` | `null` | The placeholder of every image, as for `Image` |
| `descriptionLabel` | `null` | The words of the summary of each image's `description`; `image.description` when null |
| `layout` | `null` | `carousel`: a row that scrolls and snaps, which the keyboard reaches (`hasLayoutCarousel`, `tabindex="0"`), its markers and buttons drawn by `::scroll-marker` and `::scroll-button()` where the browser has them; a grid otherwise |
| `previousLabel`, `nextLabel` | `null` | The names of the buttons of a carousel, carried by the list in `data-previous` and `data-next`, `gallery.previous` and `gallery.next` when null; each marker is named by the `data-marker` of its `li`, the text alternative of its image or its rank |
| `captionPosition` | `'below'` | Where the caption of each image stands, as for `Image`; a lightbox keeps its own under its thumbnail |
| `frame`, `pixelated` | `null`, `false` | The frame and the pixel art of every image, as for `Image`; in a lightbox, the frame on the thumbnail alone |

## Lightbox

`<twig:Lightbox>`: a `div` of class `isLightbox`, controller `lightbox`, holding the thumbnail in a button of class
`isLightboxTrigger` that opens, by `command="show-modal"` and `commandfor`, a `dialog` of class `isLightboxDialog` with
`closedby="closerequest"`, its full image and its close button `isLightboxClose`.

| Prop | Default | |
|---|---|---|
| `id` | required | Unique in the page; the dialog's is `lightbox-<id>` |
| `src`, `alt`, `width`, `height` | required | The thumbnail; `alt` also names the dialog, the caption when it is empty |
| `srcset`, `sizes`, `sources`, `aspect`, `fit`, `position` | | The thumbnail's, as for `Picture` |
| `full` | `null` | The image of the dialog, `{src, width, height, srcset, sizes, sources}`, shown whole, sized `100vw` unless it has `sizes`; the thumbnail when null |
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | Under the thumbnail and under the full image |
| `openLabel` | `null` | Words read after the text alternative in the button |
| `closeLabel` | `null` | What screen readers read for the close button; `lightbox.close` when null |
| `isLightDismiss` | `false` | Whether a click outside closes the dialog too |
| `deferred`, `placeholder`, `preview` | `false`, `null`, `null` | The thumbnail's, as for `Image` |
| `description`, `descriptionLabel` | `null` | A long description after the thumbnail, outside its button, which it describes, and the words of its `summary`, `image.description` when null |
| `frame`, `transition` | `null` | The thumbnail's, as for `Image`; the full image is shown bare |
| `pixelated` | `false` | Pixel art, the thumbnail and the full image |

## Hotspots

`<twig:Hotspots>`: a `div` of `data-slot` `hotspots` holding a `Picture` of the `image` recipe and, over it, a `ul` of
`data-slot` `hotspots-list` named by `label`, each point a `li` of `data-slot` `hotspot` holding its link; in a `figure`
with its caption, credit and license. An image the `image` recipe refuses draws nothing.

| Prop | Default | |
|---|---|---|
| `src`, `alt`, `width`, `height` | required | The image, as for `Image` |
| `label` | required | The name of the list of points for screen readers |
| `spots` | `[]` | Each `{x, y, label, href}`: its place as percentages of the width from the left and of the height from the top, kept within 100, its words and its address |
| `sources`, `srcset`, `sizes`, `priority`, `placeholder` | | The image's, as for `Picture` |
| `caption`, `credit`, `license`, `licenseHref` | `null` | Under the image, in a `figure` |
| `frame`, `pixelated` | `null`, `false` | The image's, as for `Image`, but never `token`, whose crop would move the points |

Each point carries the classes `hasHotspotX0` to `hasHotspotX100` and `hasHotspotY0` to `hasHotspotY100`, its place to
the nearest five per cent, and `data-x` and `data-y`, its exact place, which phil-ux reads through a typed `attr()` where
the browser does; never a `style`. A point without words, without an address, with a `javascript:`, `vbscript:` or
`data:` address, or whose place is not a number from 0 up, is left out; without a point, there is no list. `id` and
`class` reach the `div`.

## Hero

`<twig:Hero>`: a `div` of class `isHero` holding a `div` of class `isHeroMedia`, its `Picture` laid out `full-width`
and covering the box, then a `div` of class `isHeroContent`, its content over the image.

| Prop | Default | |
|---|---|---|
| `src`, `alt`, `width`, `height` | required | The image, as for `Image`; `alt` empty when it only sets the scene |
| `sources`, `srcset`, `placeholder`, `preview`, `position` | | The image's, as for `Picture` |
| `sizes` | `null` | `100vw` when null |
| `priority` | `true` | The main image of the page: loaded at once, fetched first, preloaded through WebLink |
| `size` | `'screen'` | `screen` (`hasHeroScreen`), `large` (`hasHeroLarge`) or `auto` |
| `align` | `'end'` | Where the content stands in the height: `start` (`hasHeroStart`), `center` (`hasHeroCenter`) or `end` |

| Block | |
|---|---|
| `content` | What stands over the image, on its veil |

An image the `image` recipe refuses leaves the content alone. `id` and `class` reach the root.

## Video

`<twig:Video>`: a `video` of class `isVideo` with `controls`, `playsinline` and `preload="none"`, its `source` and
`track` elements, then a link to the first source; in a `figure` with its transcript, caption, credit, license and
creation. Without a source left, nothing is drawn.

| Prop | Default | |
|---|---|---|
| `width`, `height` | required | The size of the video, to reserve its space |
| `src` | `null` | A single source |
| `sources` | `[]` | Each `{src, type}`, after `src`; a `data:` source, a type other than `video/*` or a refused host leaves it out |
| `poster` | `null` | The image shown until it plays: an address the `image` recipe would show, or a `data:image/` one |
| `tracks` | `[]` | Each `{src, srclang, label, kind, default}`, a WebVTT file: `kind` `captions`, the default, `subtitles`, `descriptions` or `chapters`; `srclang` a tag of BCP 47, private ones included; one given twice is written once |
| `preload` | `'none'` | `none` or `metadata`; any other value is `none` |
| `muted`, `loop` | `false` | For a short silent clip |
| `label` | `null` | The name of the video, `aria-label`, when no caption names it |
| `fallbackLabel` | `null` | The words of the link a browser that plays no video shows; `video.download` when null |
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | As for `Image` |
| `transcript` | `null` | A disclosure after the video, which describes it through `aria-describedby` |
| `transcriptLabel` | `null` | The words of its summary; `video.transcript` when null |

There is no autoplay: an `autoplay` attribute is left out. Its addresses are checked as those of an image, by
`image_origin()`. `id` and `class` reach the `video`.

## Figure

`<twig:Figure>`: a `div` of class `isFigureGroup` holding the images of its content, in a `figure` with one caption,
credit, license and creation for all; the `div` alone without them.

| Prop | Default | |
|---|---|---|
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | As for `Image`, written once under the images |
| `columns` | `null` | `2`, `3` or `4` columns on every screen (`hasTwoColumns`…); as many as the container allows when null |

| Block | |
|---|---|
| `content` | The images, each an `Image` or a `Picture` without a caption of its own |

`id`, `class` and `lang` reach the `div`; `lang` reaches the caption, the credit and the license too.

## ReactionButton

`<twig:ReactionButton>`: a `<button type="submit">` of class `isReaction`, with `aria-pressed`; or a `<span>` of the
same class when `interactive` is false. The emoji and the visible counter are hidden from screen readers, which read
the label and `countLabel`; the class makes a target 2.75rem wide and tall. No counter is written at zero.

| Prop | Default | |
|---|---|---|
| `label` | required | The name of the reaction |
| `emoji` | `null` | The Unicode emoji |
| `image` | `null` | The address of the image, when the reaction has no emoji |
| `imageAlt` | `null` | The replacement text of the image; `label` when null |
| `count` | `null` | The counter; none is shown when null |
| `countLabel` | `null` | What screen readers read instead of the counter |
| `pressed` | `false` | Whether this reaction is the viewer's |
| `interactive` | `true` | A button, or plain text |

## ReactionPicker

`<twig:ReactionPicker>`: a `<details>` of class `isReactionPicker`, controller `phil--reactions-bundle--picker` of
`phil/reactions-bundle`, written inside the form that receives its buttons. The search field stays `hidden` until the
controller shows it; each button works without it. Of the `attributes` of an option, only `name`, `value`, `title`,
`data-*` and `aria-*` are written: an event handler or a `formaction` given there is left out.

| Prop | Default | |
|---|---|---|
| `label` | required | The name of the disclosure |
| `groups` | required | The headings, `{label, options}`, each option `{label, emoji, image, imageAlt, attributes}`, the attributes written on its button |
| `searchLabel` | `null` | The name of the search field; `reaction_picker.search` when null |
| `emptyLabel` | `null` | What is shown when the search finds nothing; `reaction_picker.empty` when null |
| `resultsLabel` | `null` | What screen readers hear after a search; `reaction_picker.results` when null |

## AutosaveStatus

`<twig:AutosaveStatus>`: a block of class `isStack`, inside a form whose tag carries the controller
`phil--forms-autosave-bundle--autosave` of `phil/forms-autosave-bundle`. It holds a paragraph of class `isMuted`,
`role="status"` and `aria-live="polite"`, the target `status`; and the notice, of class `isCluster`, `role="group"` and
`hidden`, the target `notice`, with its paragraph `message` and three buttons, targets and actions `useServer` (hidden),
`discard` and `dismiss`. The controller writes the messages and shows the buttons each notice needs.

| Prop | Default | |
|---|---|---|
| `discardLabel` | `null` | The button that puts the shown values back and forgets the draft; `autosave_status.discard` when null |
| `dismissLabel` | `null` | The button that hides the notice and keeps the values in the form; `autosave_status.dismiss` when null |
| `useServerLabel` | `null` | The button that puts the newer draft of another device or tab in the form; `autosave_status.use_server` when null |

## ComingSoon

`<twig:ComingSoon>`: a block of class `isSplit isFullHeight`.

| Prop | Default | |
|---|---|---|
| `logoSrc`, `logoAlt` | required | The logo's image and name |
| `eyebrow` | required | The label above the headline |
| `words` | required | The headline's word, or words |
| `logoWebp`, `logoHref` | `null` | The logo's WebP source and link |
| `theme`, `locale` | `null` | Replace `{theme}` and `{locale}` in the logo's sources |
| `headlineText` | `null` | Static text before the headline's words |
| `paragraphs` | `[]` | Paragraphs under the headline, escaped |
| `illustrations` | `[]` | The illustration's candidates; none leaves the column out |
| `illustrationAlt` | `''` | The illustration's text alternative |
| `seed` | `null` | The illustration's seed |
| `landmarks` | `true` | `header` and `main`, or `div` when the layout has them |
| `logoWidth`, `logoHeight` | `null` | The logo's size, to reserve its space |
| `logoPriority` | `false` | The logo preloaded through WebLink and fetched first |
| `logoLayout`, `logoAspect`, `logoFit`, `logoPosition` | `null` | The logo's layout, ratio, fit and crop, as for `Image` |
| `illustrationLoading` | `lazy` | `eager` loads the illustration at once |

| Block | |
|---|---|
| `content` | More content under the paragraphs |

## LoginForm

`<twig:LoginForm>`: a `section` of class `isCard isLoginForm`, its form of plain elements posting the field names the
form login of Symfony Security reads. By default the focus stays at the start of the page, where the skip link is the
first stop of the keyboard (WCAG 2.4.1); on a page that is only the form, `:autofocus="true"` starts it on the user
name, or on the password when the user name is written back. The error is a live alert, which both fields name.

| Prop | Default | |
|---|---|---|
| `action` | required | The `check_path` of the firewall |
| `title`, `usernameLabel`, `passwordLabel`, `submitLabel` | required | The texts of the card |
| `description` | `null` | A sentence under the title |
| `id` | `'login'` | The prefix of the identifiers of the fields |
| `usernameField`, `passwordField` | `'_username'`, `'_password'` | The names of the fields |
| `usernameType` | `'username'` | `email` for an email field and its autocompletion |
| `lastUsername` | `''` | The user name written back |
| `autofocus` | `false` | The focus in the form when the page opens |
| `error` | `null` | The message of the last failed attempt, translated; empty is none |
| `csrfToken`, `csrfField` | `null`, `'_csrf_token'` | The CSRF token and the name of its hidden field |
| `rememberLabel`, `rememberField` | `null`, `'_remember_me'` | A "remember me" checkbox, left out without its label |
| `forgotHref`, `forgotLabel` | `null` | The link to a forgotten password, written when both are given |
| `signupHref`, `signupLabel` | `null` | The link to the sign-up page, written when both are given |

| Block | |
|---|---|
| `content` | More fields before the button: a hidden target path, a captcha |

## SignupForm

`<twig:SignupForm>`: a `section` of class `isCard isSignupForm`: an optional name, the email address, the new password
and its optional repetition, each in a `field` with its errors, which the field names by `aria-describedby`. The
values are written back after a refused submission, never a password.

| Prop | Default | |
|---|---|---|
| `action` | required | The address the form posts to |
| `title`, `emailLabel`, `passwordLabel`, `submitLabel` | required | The texts of the card |
| `description` | `null` | A sentence under the title |
| `id` | `'signup'` | The prefix of the identifiers of the fields |
| `nameLabel`, `confirmLabel` | `null` | The name field and the repeated password, left out without their labels |
| `passwordHint` | `null` | The rule of the password, under its field |
| `passwordMinLength` | `12` | The `minlength` of the password fields |
| `nameField`, `emailField`, `passwordField`, `confirmField` | `'name'`, `'email'`, `'password'`, `'password_confirmation'` | The names of the fields |
| `values` | `{}` | The values written back, by field name |
| `errors` | `{}` | The error messages, by field name |
| `csrfToken`, `csrfField` | `null`, `'_token'` | The CSRF token and the name of its hidden field |
| `loginHref`, `loginLabel` | `null` | The link to the sign-in page, written when both are given |

| Block | |
|---|---|
| `content` | More fields before the button: the acceptance of the terms, a consent |

## The recipes named after the Shadcn kit

These recipes keep the names of the Shadcn kit of the Toolkit, where they came from. Their HTML is built on elements
and on the classes of phil-ux. The classes of the sizes and variants: `secondary` is `isSecondary`, `outline` `isOutline`, `ghost` `isGhost` and `link`
`isLink`; `xs` and `sm` are `isSmall`, `lg` `isLarge`, the `icon` sizes `hasIcon isIconOnly`. `Button` and `Alert`
take the shared vocabulary of colours instead (below).
The texts of a recipe are props or blocks. A `null` prop whose line names a message, such as `dialog.close`, takes it
from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the application
overrides any of them in its own catalog. Such a recipe requires the Translation component and the bundle registered,
without which the key would be written in place of the words. The page gives the other texts, in its language.

## Badge

A short label: a tag, a status, a count.

`<twig:Badge>`

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | The visual style variant. |
| `as` | `'span'` | The HTML tag to render; use `a` when the badge navigates. |
| `color` | `null` | A CSS colour replacing the colour of the variant, in a data attribute the stylesheet reads where the browser types attr(); anything else than a colour is left out. |

No `style` attribute: the colour is written in `data-color`, which phil-ux reads through a typed `attr()` where the
browser reads one, Chromium 133 and later; elsewhere the badge keeps the colour of its variant, and a class of the site
setting `--phil-badge-color` works everywhere. A strict Content Security Policy keeps it. The colour keeps its hue, its
lightness moved as far as its text needs to reach 4.5:1 in the scheme of the page.

## Button

A button, or a link that looks like one with `as="a"`.

`<twig:Button>`: a `button` of type `button`, dressed by its element in phil-ux, or an `a` of class `isButton` with
`as="a"`. Its colour comes from the shared vocabulary: `primary`, the look of the element, writes no class;
`secondary`, `success`, `warning`, `danger` and `neutral` write `isSecondary`, `isSuccess`, `isWarning`, `isDanger`
and `isNeutral`. `outline`, `ghost` and `link` are looks, kept in `variant` until they become props of their own.
`destructive` is `danger` and `default` is `primary`, without an alias: an unknown value fails the rendering where Twig
is strict. No `data-variant` nor `data-size`. `loading` writes `aria-busy="true"`, which phil-ux dresses with a
spinner; the button stays enabled.

| Prop | Default | |
|---|---|---|
| `variant` | `'primary'` | `primary`, `secondary`, `success`, `warning`, `danger`, `neutral`; until lot C, `outline`, `ghost`, `link` |
| `size` | `'default'` | The button size. |
| `as` | `'button'` | The HTML tag to render; use `a` when the button navigates. |
| `loading` | `false` | Whether an action is running: `aria-busy`, never `disabled`. |

## ButtonGroup

Buttons that belong together, joined: a view switcher, the previous and next periods.

Components: `<twig:ButtonGroup>`, `<twig:ButtonGroup:Separator>`, `<twig:ButtonGroup:Text>`.

`<twig:ButtonGroup>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'horizontal'` | The layout direction of the button group. |

`<twig:ButtonGroup:Separator>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'vertical'` | The separator orientation. |

`<twig:ButtonGroup:Text>`

| Prop | Default | |
|---|---|---|
| `as` | `'div'` | The HTML tag to render. |

## Card

A card: its picture, a header, its content and a footer.

Components: `<twig:Card>`, `<twig:Card:Action>`, `<twig:Card:Content>`, `<twig:Card:Description>`, `<twig:Card:Footer>`,
`<twig:Card:Header>`, `<twig:Card:Title>`.

`<twig:Card>`

| Prop | Default | |
|---|---|---|
| `size` | `'default'` | Size variant of the card. |
| `as` | `'article'` | The HTML tag to render. |

`<twig:Card:Title>`

| Prop | Default | |
|---|---|---|
| `level` | `3` | The level of the heading, kept between 1 and 6. |

## Empty

What a list shows when it has nothing: a picture, a title, a sentence, and what to do.

Components: `<twig:Empty>`, `<twig:Empty:Content>`, `<twig:Empty:Description>`, `<twig:Empty:Header>`,
`<twig:Empty:Media>`, `<twig:Empty:Title>`.

`<twig:Empty:Media>`

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | The media display style. |

## Popover

A panel opened by a button, on the HTML popover API: it opens and closes, Escape and a click outside close it, without
JavaScript; the stylesheet places it against its button, which it follows while the page scrolls.

Components: `<twig:Popover>`, `<twig:Popover:Content>`, `<twig:Popover:Trigger>`.

`<twig:Popover>`

| Prop | Default | |
|---|---|---|
| `name` | `null` | Group name shared by mutually exclusive popovers, so only one is open at a time. |
| `open` | `false` | Whether the popover is open on initial render. |
| `id` | `null` | The identifier of the panel, generated when left out. |

`<twig:Popover:Content>`

| Prop | Default | |
|---|---|---|
| `side` | `'bottom'` | Which side of the trigger the content appears on, `left` being the start of the reading direction. |
| `align` | `'center'` | Alignment of the content along the cross axis. |

The trigger and close elements take `popover_trigger_attrs`: `<twig:Button {{ ...popover_trigger_attrs }}>`.

The controller `popover`:

| Kind | Name | |
|---|---|---|
| Value | `open`, `name` | As the props |
| Target | `trigger`, `content` | The button and the panel |
| Action | `toggle`, `close` | Open and close; on an invoker the browser does it |
| Action | `sync` | Follows the `toggle` event of the panel: state, focus |
| Action | `handleGroupOpen`, `handleOutsideClick`, `handleEscape` | The group of popovers; a click outside and Escape where the popover API is missing |

## QrCode

A QR code in a figure, with what it holds written beside it, a link for a web address, drawn on the server by
`phil/qr-code-bundle`.

`<twig:QrCode>`

| Prop | Default | |
|---|---|---|
| `content` | `required` | A text, or the array of a typed content of the bundle. |
| `alt` | `''` | The name of the image for screen readers. |
| `caption` | `true` | Whether what the code holds is written beside it. |
| `size` | `null` | The width and height of the image in pixels; the size of the bundle when null. |
| `level` | `null` | The error correction level, L, M, Q or H; the level of the bundle when null. |
| `logo` | `''` | The name of a logo of the configuration of the bundle. |

## Tabs

Tabs over panels. Without JavaScript every panel shows; with it, one at a time, the arrows, Home and End moving between
the tabs.

Components: `<twig:Tabs>`, `<twig:Tabs:Content>`, `<twig:Tabs:List>`, `<twig:Tabs:Trigger>`.

`<twig:Tabs>`

| Prop | Default | |
|---|---|---|
| `defaultValue` | `''` | Define the open Tabs at initial rendering; the first one when empty. |
| `orientation` | `'horizontal'` | Define the visual orientation. |

`<twig:Tabs:Content>`

| Prop | Default | |
|---|---|---|
| `value` | `required` | Unique suffix identifier for generating Tabs internal IDs. |

`<twig:Tabs:List>`

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | The visual style variant. |

`<twig:Tabs:Trigger>`

| Prop | Default | |
|---|---|---|
| `value` | `required` | Unique suffix identifier for generating Tabs internal IDs. |

The controller `tabs`:

| Kind | Name | |
|---|---|---|
| Value | `activeTab` | The tab shown |
| Target | `trigger`, `tab` | The tabs and the panels |
| Action | `open` | Shows the tab clicked |
| Action | `move` | The arrows, Home and End |

## Accordion

Sections that open and close, on `details` and `summary`, with no script: the browser keeps one open at a time through
the `name` its items share.

Components: `<twig:Accordion>`, `<twig:Accordion:Content>`, `<twig:Accordion:Item>`, `<twig:Accordion:Trigger>`.

`<twig:Accordion>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier for the Accordion, and the `name` its items share when one opens at a time. |
| `multiple` | `false` | Whether multiple items can be opened at once. |
| `defaultValue` | `null` | Value(s) of the item(s) to open by default. |

`<twig:Accordion:Item>`

| Prop | Default | |
|---|---|---|
| `value` | `required` | Unique value for this accordion item. |
| `open` | `false` | Whether the item is open by default. |
| `disabled` | `false` | Whether the item is disabled. |

No controller: Tab moves between the summaries, Enter and Space open them (DA-09). The accordion and its parts are
dressed by their `data-slot`, with no class.

## Dialog

A modal window, on the native `dialog` element and its invokers: the browser makes the page inert, keeps the focus
inside, closes it on Escape and gives the focus back.

Components: `<twig:Dialog>`, `<twig:Dialog:Close>`, `<twig:Dialog:Content>`, `<twig:Dialog:Description>`,
`<twig:Dialog:Footer>`, `<twig:Dialog:Header>`, `<twig:Dialog:Title>`, `<twig:Dialog:Trigger>`.

`<twig:Dialog>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier used to generate internal Dialog IDs. |
| `open` | `false` | Whether the dialog is open on initial render. |

`<twig:Dialog:Content>`

| Prop | Default | |
|---|---|---|
| `showCloseButton` | `true` | Whether to display the close button. |
| `closeLabel` | `null` | What screen readers read for the close button; `dialog.close` when null. |
| `isLightDismiss` | `false` | Whether a click outside closes it too; for one that holds nothing to lose. |

The trigger and close elements take `dialog_close_attrs`, `dialog_trigger_attrs`: `<twig:Button {{ ...dialog_close_attrs
}}>`.

The controller `dialog`:

| Kind | Name | |
|---|---|---|
| Value | `open` | As the prop |
| Target | `trigger`, `dialog` | The button and the element |
| Action | `open`, `close` | Show and close it, modal |
| Action | `closeOnClickOutside`, `closed` | A click on the backdrop, with `isLightDismiss`; the trigger told when the browser closed it |

## Sheet

A panel sliding from an edge of the screen: a `Dialog` that keeps to one side, with the same controller.

Components: `<twig:Sheet>`, `<twig:Sheet:Close>`, `<twig:Sheet:Content>`, `<twig:Sheet:Description>`,
`<twig:Sheet:Footer>`, `<twig:Sheet:Header>`, `<twig:Sheet:Title>`, `<twig:Sheet:Trigger>`.

`<twig:Sheet>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier used to generate internal Sheet IDs. |
| `side` | `'right'` | Which edge the sheet slides in from. |
| `open` | `false` | Whether the sheet is open on initial render. |

`<twig:Sheet:Content>`

| Prop | Default | |
|---|---|---|
| `showCloseButton` | `true` | Whether to display the close button. |
| `closeLabel` | `null` | What screen readers read for the close button; `sheet.close` when null. |
| `isLightDismiss` | `false` | Whether a click outside closes it too; for one that holds nothing to lose. |

The trigger and close elements take `sheet_close_attrs`, `sheet_trigger_attrs`: `<twig:Button {{ ...sheet_close_attrs
}}>`.

## Switch

An on and off control: a checkbox with the role `switch`, which the browser checks and submits without JavaScript.

`<twig:Switch>`

| Prop | Default | |
|---|---|---|
| `size` | `'default'` | The switch size. |
| `checked` | `false` | Whether the switch is initially checked. |

## Tooltip

A short description of a control, shown on hover and focus: it can be hovered, stays until left, and Escape dismisses it
(WCAG 1.4.13).

Components: `<twig:Tooltip>`, `<twig:Tooltip:Content>`, `<twig:Tooltip:Trigger>`.

`<twig:Tooltip>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier for the tooltip. |
| `delayDuration` | `0` | Delay in milliseconds before showing the tooltip. |

`<twig:Tooltip:Content>`

| Prop | Default | |
|---|---|---|
| `side` | `'top'` | The preferred side to display the tooltip, `left` being the start of the reading direction. |
| `sideOffset` | `0` | The distance in pixels from the trigger. |

The trigger and close elements take `tooltip_trigger_attrs`: `<twig:Button {{ ...tooltip_trigger_attrs }}>`.

The controller `tooltip`:

| Kind | Name | |
|---|---|---|
| Value | `delayDuration`, `wrapperSelector` | The delay; the wrapper when it is moved out of the controller |
| Target | `trigger`, `wrapper` | The control and the popover that holds the tooltip |
| Action | `show`, `hide` | On hover and focus, and on the tooltip itself |

## Pagination

The links between the pages of a list.

Components: `<twig:Pagination>`, `<twig:Pagination:Content>`, `<twig:Pagination:Ellipsis>`, `<twig:Pagination:Item>`,
`<twig:Pagination:Link>`, `<twig:Pagination:Next>`, `<twig:Pagination:Previous>`.

Its words come from the messages `pagination.*` of the `phil_ux_kit` domain, in the language of the page; a prop left to
`null` takes its message. `Pagination:Previous` and `Pagination:Next` without an `href`, or with a null or empty one,
keep their place with `role="link"` and `aria-disabled="true"`, out of the focus.

`<twig:Pagination>`

| Prop | Default | |
|---|---|---|
| `label` | `null` | The name of the navigation for screen readers; `pagination.label` when null. |

`<twig:Pagination:Ellipsis>`

| Prop | Default | |
|---|---|---|
| `text` | `null` | What screen readers read instead of the ellipsis; `pagination.more` when null. |

`<twig:Pagination:Link>`

| Prop | Default | |
|---|---|---|
| `active` | `false` | Whether this is the current page. |
| `size` | `'icon'` | The button size. |

`<twig:Pagination:Next>`

| Prop | Default | |
|---|---|---|
| `text` | `null` | The label text; `pagination.next` when null. |
| `label` | `null` | What screen readers read for the link, which holds the label text; `pagination.next_label` when null. |

`<twig:Pagination:Previous>`

| Prop | Default | |
|---|---|---|
| `text` | `null` | The label text; `pagination.previous` when null. |
| `label` | `null` | What screen readers read for the link, which holds the label text; `pagination.previous_label` when null. |

## Carousel

Slides in a row, on native scroll snapping: they scroll by touch, trackpad and keyboard without JavaScript; the
controller adds the buttons, the arrows and, on request, the automatic play. `::scroll-button()` being in one engine
alone, the buttons do not rely on it.

Components: `<twig:Carousel>`, `<twig:Carousel:Content>`, `<twig:Carousel:Item>`, `<twig:Carousel:Next>`,
`<twig:Carousel:Previous>`.

`<twig:Carousel>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'horizontal'` | The axis the slides scroll along. |
| `align` | `'center'` | The alignment of the selected slide inside the viewport. |
| `loop` | `false` | Whether the carousel wraps around after the last slide. |
| `options` | `{}` | Extra options read by the controller, merged over `align` and `loop`. |
| `autoplay` | `0` | The delay in milliseconds between two automatic slide changes. Zero disables autoplay. |
| `label` | `null` | The accessible name of the carousel region; `carousel.label` when null. |
| `roleDescription` | `null` | What the carousel is announced as; `carousel.role` when null. |
| `pauseLabel` | `null` | The text of the button while the slides play; `carousel.pause` when null. |
| `playLabel` | `null` | The text of the button once paused; `carousel.play` when null. |
| `slideLabel` | `null` | The name of each slide, `{index}` and `{count}` replaced: its position from 1 and the number of slides; `carousel.slide` when null. |

`<twig:Carousel:Item>`

| Prop | Default | |
|---|---|---|
| `roleDescription` | `null` | What the slide is announced as; `carousel.slide_role` when null. |
| `index` | `null` | The position of the slide from 1, with `count`; the controller numbers the slides without it. |
| `count` | `null` | The number of slides, with `index`. |
| `label` | `null` | The name of the slide, in place of its position. |

Each slide is named by its position, "2 of 5", as the WAI-ARIA Authoring Practices ask of a carousel: by the template
when the item has `index` and `count`, else by the controller once connected; `label`, or an `aria-label` written by
the application, wins. `slideLabel="{index} sur {count}"` names them in another language. The slides scroll in a group
that carries the name of the carousel and takes the focus: the arrows scroll it, without a script too.

`<twig:Carousel:Next>`

| Prop | Default | |
|---|---|---|
| `variant` | `'outline'` | The button style variant. |
| `size` | `'icon-sm'` | The button size. |
| `text` | `null` | The accessible label of the button; `carousel.next` when null. |

`<twig:Carousel:Previous>`

| Prop | Default | |
|---|---|---|
| `variant` | `'outline'` | The button style variant. |
| `size` | `'icon-sm'` | The button size. |
| `text` | `null` | The accessible label of the button; `carousel.previous` when null. |

The controller `carousel`:

| Kind | Name | |
|---|---|---|
| Value | `orientation`, `options`, `autoplay`, `pauseLabel`, `playLabel` | As the props, `loop` read from `options` |
| Target | `viewport`, `previous`, `next`, `toggle` | The scroller, the buttons, the pause button |
| Action | `scrollPrev`, `scrollNext`, `handleKeydown`, `update` | One slide at a time, the arrows, the buttons `aria-disabled` at the ends, where they keep the focus |
| Action | `hold`, `release`, `toggleAutoplay` | Automatic play held or paused |
| Event | `carousel:select` | `{index, count}` when the slide changes |

## Spinner

What shows while something loads; phil-ux stills it under `prefers-reduced-motion`.

`<twig:Spinner>`

| Prop | Default | |
|---|---|---|
| `label` | `null` | The accessible label announced to assistive technologies; `spinner.label` when null. |

## Skeleton

A placeholder for content on its way, hidden from screen readers; phil-ux stills it under `prefers-reduced-motion`.

## SkipLink

A link past the blocks repeated on every page, first in the body, hidden until the keyboard reaches it (WCAG 2.4.1).

`<twig:SkipLink>`

| Prop | Default | |
|---|---|---|
| `target` | `'main'` | The identifier of the element the link leads to, usually the `main` element. |
| `text` | `null` | The text of the link, which the content of the component replaces; `skip_link.text` when null. |

## Alert

A message that stands out: an error, a confirmation.

Components: `<twig:Alert>`, `<twig:Alert:Action>`, `<twig:Alert:Description>`, `<twig:Alert:Title>`.

`<twig:Alert>`: a `div` of `data-slot="alert"`, its parts of `data-slot` `alert-title`, `alert-description` and
`alert-action`, dressed by phil-ux through their slots, with no class. Its colour comes from the shared vocabulary:
`neutral` and `secondary` write no class, `primary`, `success`, `warning` and `danger` a tone of phil-ux. `destructive`
is `danger` and `default` is `neutral`, without an alias: an unknown value fails the rendering where Twig is strict. It
takes **no role of its own**: a notice rendered with the page is read in its flow; give `role="status"` to one written
later, and `role="alert"` only to an urgent one, which interrupts.

| Prop | Default | |
|---|---|---|
| `variant` | `'neutral'` | `neutral`, `primary`, `secondary`, `success`, `warning` or `danger` |

## Avatar

The picture of a person, over the initials that show when it is missing or broken, without script.

Components: `<twig:Avatar>`, `<twig:Avatar:Badge>`, `<twig:Avatar:Fallback>`, `<twig:Avatar:Group>`,
`<twig:Avatar:GroupCount>`, `<twig:Avatar:Image>`.

`<twig:Avatar>`

| Prop | Default | |
|---|---|---|
| `size` | `'default'` | The avatar size. |

## Input

A text field; any attribute reaches the element.

## Label

The name of a form control.

## Select

The `select` element of the browser, to choose one option from a list, submitted with the form under its `name`. Where
the browser supports `appearance: base-select`, phil-ux dresses its button and its list to the theme, and an option may
hold markup such as an icon; elsewhere it is the select of the system. No JavaScript: the list, the keys, the typeahead
and the announcements are the browser's. A `multiple` select, or one with a `size`, stays a native list box. Inside a
`Field` with `for`, it takes that identifier and the field's links, unless it is given its own.

Components: `<twig:Select>`, `<twig:Select:OptGroup>`, `<twig:Select:Option>`.

| Prop | Default | |
|---|---|---|
| `size` | `'default'` | `default` or `sm`, on `<twig:Select>`, written as `data-size` |
| `label` | required | The name of the group, on `<twig:Select:OptGroup>` |

## Separator

A line between two parts of a page.

`<twig:Separator>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'horizontal'` | The separator orientation. |
| `decorative` | `true` | Whether the separator is purely decorative (not semantic). |

## Textarea

A field of several lines.

## Checkbox

A checkbox, drawn by phil-ux.

## Breadcrumb

Where the page sits in the site.

Components: `<twig:Breadcrumb>`, `<twig:Breadcrumb:Ellipsis>`, `<twig:Breadcrumb:Item>`, `<twig:Breadcrumb:Link>`,
`<twig:Breadcrumb:List>`, `<twig:Breadcrumb:Page>`, `<twig:Breadcrumb:Separator>`.

`<twig:Breadcrumb>`

| Prop | Default | |
|---|---|---|
| `label` | `null` | The name of the navigation for screen readers; `breadcrumb.label` when null. |

`<twig:Breadcrumb:Ellipsis>`

| Prop | Default | |
|---|---|---|
| `text` | `null` | What screen readers read instead of the ellipsis; `breadcrumb.more` when null. |

## DropdownMenu

A menu of actions opened by a button, on the popover API: Escape and a click outside close it and the focus goes back to
the button.

The keyboard follows WAI-ARIA and differs from the Shadcn kit in two ways: a submenu opens at the arrow towards its end
side (the right arrow, or the left one right to left) and not only at Enter; and Escape on a dialog is left to the
browser, which closes the top one alone when dialogs are nested, instead of closing them all. Escape in a submenu closes
that submenu and gives the focus back to the item that opened it.

Components: `<twig:DropdownMenu>`, `<twig:DropdownMenu:CheckboxItem>`, `<twig:DropdownMenu:Content>`,
`<twig:DropdownMenu:Group>`, `<twig:DropdownMenu:Item>`, `<twig:DropdownMenu:Label>`, `<twig:DropdownMenu:RadioGroup>`,
`<twig:DropdownMenu:RadioItem>`, `<twig:DropdownMenu:Separator>`, `<twig:DropdownMenu:Shortcut>`,
`<twig:DropdownMenu:Sub>`, `<twig:DropdownMenu:SubContent>`, `<twig:DropdownMenu:SubTrigger>`,
`<twig:DropdownMenu:Trigger>`.

`<twig:DropdownMenu>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier used to generate the internal DropdownMenu IDs. |
| `open` | `false` | Whether the menu is open on initial render. |
| `side` | `'bottom'` | Which side of the trigger the menu appears on, `left` being the start of the reading direction. |
| `align` | `'start'` | Alignment of the menu along the cross axis. |

`<twig:DropdownMenu:CheckboxItem>`

| Prop | Default | |
|---|---|---|
| `checked` | `false` | Whether the checkbox is initially checked. |
| `disabled` | `false` | Whether the item is disabled. |
| `closeOnSelect` | `false` | Whether selecting the item closes the menu. |

`<twig:DropdownMenu:Item>`

| Prop | Default | |
|---|---|---|
| `as` | `'button'` | The HTML tag to render. |
| `disabled` | `false` | Whether the item is disabled. |
| `inset` | `false` | Whether the item is inset with extra start padding. |
| `variant` | `'default'` | The visual style variant. |
| `closeOnSelect` | `true` | Whether selecting the item closes the menu. |

`<twig:DropdownMenu:Label>`

| Prop | Default | |
|---|---|---|
| `inset` | `false` | Whether the label is inset with extra start padding. |

`<twig:DropdownMenu:RadioGroup>`

| Prop | Default | |
|---|---|---|
| `value` | `null` | The currently selected value. |

`<twig:DropdownMenu:RadioItem>`

| Prop | Default | |
|---|---|---|
| `value` | `required` | The value submitted when this radio is selected. |
| `checked` | `false` | Whether this radio is initially checked. |
| `disabled` | `false` | Whether the item is disabled. |
| `closeOnSelect` | `false` | Whether selecting the item closes the menu. |

`<twig:DropdownMenu:Sub>`

| Prop | Default | |
|---|---|---|
| `openDelay` | `0` | Delay in milliseconds before showing the sub-menu. |
| `closeDelay` | `0` | Delay in milliseconds before hiding the sub-menu. |

`<twig:DropdownMenu:SubTrigger>`

| Prop | Default | |
|---|---|---|
| `inset` | `false` | Whether the trigger is inset with extra start padding. |

The trigger and close elements take `dropdown_menu_trigger_attrs`: `<twig:Button {{ ...dropdown_menu_trigger_attrs }}>`.

The controller `dropdown-menu, dropdown-menu-sub`:

| Kind | Name | |
|---|---|---|
| Value | open; openDelay, closeDelay | As the props |
| Target | `trigger`, `content`, `item` | The menu; `trigger` and `content` for a sub-menu |
| Action | `toggle`, `sync`, `closeFromItem`, `toggleCheckbox`, `selectRadio`, `onTriggerKeydown`, `onContentKeydown` | The menu and the roles of its items |
| Action | `show`, `hide`, `sync` | The sub-menu |

## Table

A table of data, which scrolls sideways inside its own box on a small screen.

Components: `<twig:Table>`, `<twig:Table:Body>`, `<twig:Table:Caption>`, `<twig:Table:Cell>`, `<twig:Table:Footer>`,
`<twig:Table:Head>`, `<twig:Table:Header>`, `<twig:Table:Row>`.

## AlertDialog

A question that interrupts, in a modal window on the native `dialog` element with the role `alertdialog`: Escape
dismisses it, as a request to close (`closedby="closerequest"`), a click on the backdrop does not, and the focus starts
on the cancel button. It runs on the `dialog` controller, which the recipe installs with the `Dialog` recipe.

Components: `<twig:AlertDialog>`, `<twig:AlertDialog:Action>`, `<twig:AlertDialog:Cancel>`,
`<twig:AlertDialog:Content>`, `<twig:AlertDialog:Description>`, `<twig:AlertDialog:Footer>`,
`<twig:AlertDialog:Header>`, `<twig:AlertDialog:Title>`, `<twig:AlertDialog:Trigger>`.

`<twig:AlertDialog>`

| Prop | Default | |
|---|---|---|
| `id` | `required` | Unique identifier used to generate internal AlertDialog IDs. |
| `open` | `false` | Whether the alert dialog is open on initial render. |

`<twig:AlertDialog:Action>` and `<twig:AlertDialog:Cancel>`: buttons that close the alert dialog, of variant `primary`
and `outline`; any other attribute reaches the button, such as `type="submit"` and `form`.

The trigger element takes `alert_dialog_trigger_attrs`: `<twig:Button {{ ...alert_dialog_trigger_attrs }}>`.

## AspectRatio

A box kept to a ratio, its picture or video covering it.

`<twig:AspectRatio>`

| Prop | Default | |
|---|---|---|
| `ratio` | `1` | The ratio of the width to the height, a number or a quotient such as `"16 / 9"`; anything else is a square |

No `style` attribute: a common ratio, `16 / 9`, `4 / 3`, `3 / 2`, `1`, `21 / 9`, `3 / 4`, `2 / 3` or `9 / 16`, is a class,
`hasRatio16x9` and the others, which every browser reads; any other is written in `data-ratio-width` and
`data-ratio-height`, which phil-ux reads through a typed `attr()` where the browser reads one, Chromium 133 and later,
and elsewhere `--phil-aspect-ratio`, set by a class of the site, or a square. A strict Content Security Policy keeps it.

## Collapsible

A part of the page that opens and closes, on `details` and `summary`, without JavaScript: the summary is the trigger.

Components: `<twig:Collapsible>`, `<twig:Collapsible:Content>`, `<twig:Collapsible:Trigger>`.

`<twig:Collapsible>`

| Prop | Default | |
|---|---|---|
| `open` | `false` | Whether the collapsible is open on initial render. |
| `disabled` | `false` | Whether the collapsible is disabled. |

## Field

A form field — its label, its control, its help and its errors — and sets of fields under a legend.

Components: `<twig:Field>`, `<twig:Field:Content>`, `<twig:Field:Description>`, `<twig:Field:Error>`,
`<twig:Field:Group>`, `<twig:Field:Label>`, `<twig:Field:Legend>`, `<twig:Field:Separator>`, `<twig:Field:Set>`,
`<twig:Field:Title>`.

`<twig:Field>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'vertical'` | `vertical`, `horizontal`, or `responsive`, horizontal on a container of 40rem or wider |
| `invalid` | `false` | Whether the field holds an invalid value: it takes `isDanger` and `data-invalid` |
| `for` | `null` | The identifier of the control, which ties the parts to it |
| `described` | `false` | Whether a `Field:Description` follows, which the control then names |

With `for`, a `Field:Label` points at the control, a `Field:Description` and a `Field:Error` take the identifiers
`<for>-description` and `<for>-error`, and an `Input`, a `Textarea`, a `Select`, a `Checkbox` or a `Switch` inside
takes the identifier, `aria-describedby` naming the description when `described` is set and the error while `invalid`,
and `aria-invalid="true"` while `invalid` (WCAG 1.3.1, 3.3.1). So does the field of a `NumberInput`, a `ColorPicker`,
a `FileInput` or a `DatePicker`, both fields of a range alike, and the trigger of a `Select`, unless their `id` is
given. A `RadioGroup` takes `aria-describedby` and `aria-invalid`, and each of its radio buttons without an `id` takes
`<for>-<value>`: the first one's is the key of an `ErrorSummary`. Name such a group with a `Field:Set` and its
`Field:Legend` around the field rather than a `Field:Label`, which points at a single control. What the application
writes on them wins. A field links one control; a field inside another links nothing of the outer one.

`<twig:Field:Error>`: written only when there is an error: a paragraph for one, a list for several, its block in place
of `errors`. It has no role: a page that writes one later gives it `role="alert"`.

| Prop | Default | |
|---|---|---|
| `errors` | `[]` | The error messages, each escaped |

`<twig:Field:Legend>`

| Prop | Default | |
|---|---|---|
| `variant` | `'legend'` | `legend`, or `label` for the size of a label |

## ErrorSummary

The errors of a form gathered above it, each a link to its control, written only when there is one; its block is a
text between the title and the list. It takes the focus once shown, and its alert is announced. A link focuses its
control and scrolls the legend of its set, or else its label, into view, or the control when both do not fit. The summary
carries the `isErrorSummary` class of phil-ux, its title `isErrorSummaryTitle`.

Component: `<twig:ErrorSummary>`. Controller: `error-summary`.

| Prop | Default | |
|---|---|---|
| `title` | | The title, such as "There is a problem" |
| `errors` | `{}` | The messages, one or a list, by identifier of the control; for a group of radios, the first radio |
| `id` | `'error-summary'` | The identifier of the summary; its title's is `<id>-title` |
| `level` | `2` | The level of the heading, 2 to 6 |
| `focus` | `true` | Whether the summary takes the focus once shown |

## Item

One entry of a list: its media, its title and description, its actions.

Components: `<twig:Item>`, `<twig:Item:Actions>`, `<twig:Item:Content>`, `<twig:Item:Description>`,
`<twig:Item:Footer>`, `<twig:Item:Group>`, `<twig:Item:Header>`, `<twig:Item:Media>`, `<twig:Item:Separator>`,
`<twig:Item:Title>`.

`<twig:Item>`

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | `default`, `outline` or `muted` |
| `size` | `'default'` | `default` or `sm` |
| `as` | `'div'` | `div`, `a`, or `li` inside an `Item:Group`, which is a list |

`<twig:Item:Media>`, hidden from screen readers

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | `default`, `icon` or `image` |

## Kbd

A key of the keyboard, on the native `kbd` element, and the keys of a shortcut.

Components: `<twig:Kbd>`, `<twig:Kbd:Group>`.

## Progress

The progress of a task, on the native `progress` element.

`<twig:Progress>`

| Prop | Default | |
|---|---|---|
| `value` | `null` | The progress, kept between 0 and the maximum; null while it is unknown |
| `max` | `100` | The value of a finished task; 100 when it is not above 0 |

## RadioGroup

Radio buttons that share a name, in an element of role `radiogroup`: the browser checks one at a time, moves between
them with the arrows and submits it.

Components: `<twig:RadioGroup>`, `<twig:RadioGroup:Item>`.

`<twig:RadioGroup>`

| Prop | Default | |
|---|---|---|
| `name` | required | The name of the form field the radio buttons share |
| `value` | `null` | The value checked on initial render |
| `orientation` | `'vertical'` | `vertical` or `horizontal` |
| `disabled`, `required` | `false` | Set on every radio button |

`<twig:RadioGroup:Item>`: an `input` of type `radio`, named by a `Label`; `value` required, `disabled`.

## ScrollArea

A box whose content scrolls inside it, with thin scroll bars.

`<twig:ScrollArea>`

| Prop | Default | |
|---|---|---|
| `orientation` | `'vertical'` | `vertical`, `horizontal` or `both` |
| `label` | `null` | The name of the region; given, the box is a region the keyboard reaches |

## Toggle

A button that stays pressed, on a checkbox inside its label: the browser presses it and submits it with the form,
without JavaScript.

`<twig:Toggle>`

| Prop | Default | |
|---|---|---|
| `variant` | `'default'` | `default` or `outline` |
| `size` | `'default'` | `default`, `sm` or `lg` |
| `pressed`, `disabled` | `false` | The state on initial render |
| `name` | `null` | The name of the form field |
| `value` | `'on'` | The value submitted while pressed |

## ToggleGroup

Toggles that belong together: radio buttons for one choice, checkboxes for several, in a group named by `label`.

Components: `<twig:ToggleGroup>`, `<twig:ToggleGroup:Item>`.

`<twig:ToggleGroup>`

| Prop | Default | |
|---|---|---|
| `name`, `label` | required | The field name the toggles share and the name of the group |
| `type` | `'single'` | `single`, or `multiple`, whose field name ends in `[]` |
| `value` | `null` | The value, or the values, pressed on initial render |
| `variant`, `size` | `'default'` | As on `Toggle` |
| `disabled` | `false` | Set on every toggle |

`<twig:ToggleGroup:Item>`: `value` required, `disabled`.

## Recipes of this kit alone

`Logo`, `AnimatedHeadline`, `Illustration`, `Gallery`, `Lightbox`, `Hotspots`, `Hero`, `Video`, `Figure`,
`AutosaveStatus`, `ReactionButton`, `ReactionPicker`, `QrCode`, the blocks `ComingSoon`, `LoginForm` and `SignupForm`,
the two charts and the recipes below have no equivalent in the Shadcn kit.

## With the Common kit

The recipes of the Common kit of the Toolkit (`clipboard`, `closeable`, `password-visibility`, `post-link`,
`logout-link`, `sortable`, `tooltip`) are used as they are, from that kit; this kit does not copy them.

```sh
php bin/console ux:install clipboard --kit=common
```

## ColorPicker

`<twig:ColorPicker>`: a `div` of `data-slot` `color-picker`: the colour well, its text and its swatches. Controller
`color-picker`: the actions `pick`, `type` and `choose`, the targets `well`, `text` and `swatch`.

| Prop | Default | |
|---|---|---|
| `label` | required | The name the colour well is read by |
| `id` | `null` | The identifier of the field; the `for` of a `Field` around it when null |
| `name` | `null` | The name of the field |
| `value` | `#000000` | The colour, as `#rrggbb`; anything else is black |
| `swatches` | `[]` | The colours to choose from: `#rrggbb`, or maps of `value` and `label` |
| `valueLabel` | `null` | The name of the text field; `color_picker.value` when null |
| `swatchesLabel` | `null` | The name of the group of swatches; `color_picker.swatches` when null |
| `disabled` | `false` | Whether the field cannot be changed for now |

## DatePicker

`<twig:DatePicker>`: a `div` of `data-slot` `date-picker`: the date field, its button and the month in a popover.
Controller `date-picker`: the actions `toggled`, `navigate`, `choose`, `previous` and `next`, the targets `input`,
`trigger`, `panel`, `heading`, `weekdays` and `weeks`. The script gives the cells it creates the `data-slot`
`date-picker-day` and `date-picker-weekday`.

With `range`, a `div` of `data-slot` `date-picker`, class `hasRange` and role `group`: two date fields, each in a
`date-picker-part` label, and two months side by side in `date-picker-months`, each a `date-picker-calendar` with its
heading and its grid. The controller adds the actions `limit`, on the start, which writes the `min` of the end, and
`hover`, the targets `end` and `status`, a live region, and the values `rangeStartLabel` and `rangeEndLabel`; it shows
as many months as there are `weeks` targets. A day of the range carries `data-range`, `start`, `within` or `end`, and
its cell `aria-selected`. The end is never before the start in the browser; the application checks the range again on
the server.

| Prop | Default | |
|---|---|---|
| `id` | `null` | The identifier of the field, from which those of the panel are made; the `for` of a `Field` around it when null, else `date-picker` |
| `name` | `null` | The name of the field |
| `value` | `null` | The date, as `YYYY-MM-DD` |
| `min` | `null` | The first date that can be chosen |
| `max` | `null` | The last date that can be chosen |
| `label` | `null` | What screen readers call the field, without a `label` beside it |
| `locale` | `null` | The language of the month; that of the page when null |
| `firstDay` | `null` | The first day of the week, 0 for Sunday; that of the language when null |
| `openLabel` | `null` | The name of the button that opens the month; `date_picker.open` when null |
| `previousLabel` | `null` | The name of the button that goes back a month; `date_picker.previous` when null |
| `nextLabel` | `null` | The name of the button that goes forward a month; `date_picker.next` when null |
| `required` | `false` | Whether a date has to be given |
| `disabled` | `false` | Whether the field cannot be changed for now |
| `range` | `false` | Whether two fields give the start and the end of a range, chosen on two months side by side |
| `endName` | `null` | The name of the field of the end of the range |
| `endValue` | `null` | The end of the range, as `YYYY-MM-DD` |
| `startLabel` | `null` | The label of the field of the start of the range; `date_picker.start` when null |
| `endLabel` | `null` | The label of the field of the end of the range; `date_picker.end` when null |
| `rangeStartLabel` | `null` | What the name of the first day of the range ends with; `date_picker.range_start` when null |
| `rangeEndLabel` | `null` | What the name of the last day of the range ends with; `date_picker.range_end` when null |

With `range`, `id`, `name` and `value` are those of the start, `label` names the group of both fields, and
`min`, `max`, `required` and `disabled` apply to both.

## CopyButton

`<twig:CopyButton>`: a `span` of class `isCopyButton`: the button and its live region. Controller `copy-button`: the
action `copy`, the event `copy-button:copied`.

| Prop | Default | |
|---|---|---|
| `text` | `null` | The text to copy |
| `source` | `null` | The CSS selector of the element whose value or text is copied, when `text` is null |
| `label` | `null` | The name of the button; `copy_button.label` when null |
| `copiedLabel` | `null` | What the button says once the text is copied; `copy_button.copied` when null |
| `failedLabel` | `null` | What the button says when the browser refuses; `copy_button.failed` when null |
| `duration` | `2000` | How long the outcome shows, in milliseconds |

## Celebration

`<twig:Celebration>`: a `div` of class `isCelebration`: what plays it, in its block `content`, the paragraph of class
`isCelebrationMessage`, a polite live region, and the `template` of its canvas, of class `isCelebrationCanvas`, hidden
from screen readers; with `sounds`, a button of class `isCelebrationSound` before the message, `aria-pressed` while the
sounds are on. Controller `celebration`: the action `play`, whose params `message`, `effect`, `focus` and `reaction`
stand in for the props, and the action `toggleSound`; the DOM event `celebrate`, dispatched on any element or on the
window, whose `detail` may give a `message`, an `effect`, a `focus`, a selector or an element, and a `reaction`; a `<turbo-stream action="celebrate">`, which
`celebrate()` writes; the events `celebration:start` and `celebration:end`. Where motion is reduced, by the system or
by `data-motion="reduce"` on an ancestor, or where the person chose `data-celebrations="none"`, the message alone;
`data-celebrations="discreet"` draws 30 % of the pieces for 60 % of the run, and so do the celebrations of a session
after the sixth, those after the third drawing half the pieces for 80 % of the run. A device of four cores or fewer, of
two gigabytes or less, or saving data draws fewer pieces. One animation at a time on the page; the canvas set over the
page through the CSSOM, without taking a click, painted in a worker on an `OffscreenCanvas` where the browser allows it,
on the page otherwise, held while the tab is hidden, and removed at the end or when the element leaves the page; the
colours those of `--phil-color-brand-fill-loud`, `--phil-color-success-fill-loud`, `--phil-color-warning-fill-loud`,
`--phil-color-danger-fill-loud` and `--phil-color-info-fill-loud`, resolved where the canvas stands, and resolved again
when the colour scheme or an attribute of the root changes while it plays. The `wave` draws nothing: it lifts the
children of its focus, or of `main`, 24 at most, by animations of the Web Animations API added to their transforms. A
`drum-roll` says its message when its roll ends, 70 % of the run. Messages that come while one is waiting are said with
it. The images of `shapes` and `mascot` are loaded when it
connects, and drawn into bitmaps of 128 pixels across; `autoplay` waits for them. Its sounds, made by the Web Audio API,
play once the person turned them on, kept under `phil-celebrations-sound` in the local storage, and never before a
gesture on the page; with `vibrate`, `navigator.vibrate()` where it exists, when something is drawn.

| Prop | Default | |
|---|---|---|
| `message` | `''` | The words of the victory, said when it plays, and shown where motion is reduced |
| `messages` | `[]` | Words said in turn when there is no `message`, one at random each time, another than the last; `celebration_messages()` gives a set in English or French |
| `effect` | `confetti` | What is drawn: `confetti`, `fireworks`, `lasers`, `balloons`, `shooting-stars`, `streamers`, `coins`, `bubbles`, `aurora`, `spotlight`, `trophy`, `wave`, `rocket`, `rainbow`, `drum-roll`, `applause`, `reactions`, `shapes` or `mascot`; `confetti` for any other name |
| `autoplay` | `false` | Whether it plays as soon as the page shows it, the message, or the first of the messages, written in the page from the start |
| `duration` | `2500` | How long the animation runs, in milliseconds, kept by the controller between 600 and 4000 |
| `focus` | `''` | The selector of what `spotlight` lights, where `trophy` lands, `rocket` takes off and `drum-roll` rolls, and whose children `wave` lifts; the middle of the screen, or `main` for the wave, without one |
| `reaction` | `''` | What `reactions` rains, an emoji or a short word, eight characters at most; 🎉 without one |
| `shapes` | `[]` | The addresses of the images `shapes` falls in, eight at most; strips of paper without them |
| `mascot` | `''` | The address of the image that `mascot` hops across the screen; a little figure in a pointed hat without one |
| `vibrate` | `false` | Whether a device that can vibrates briefly when something is drawn |
| `sounds` | `false` | Whether the button of the sounds is shown; silent until the person turns them on |
| `soundLabel` | `null` | The label of the button of the sounds; `celebration.sounds` when null |

| Twig function | |
|---|---|
| `celebrate(message, effect, focus, reaction)` | A `<turbo-stream action="celebrate">` with the values given, each escaped, an unknown effect written as `confetti`; in a Turbo Stream response, on a Mercure topic or in the page, it plays the `Celebration` of the page |
| `celebration_messages(locale)` | The words of praise of a locale, or of the request, in English or in French, English for any other language |

## SeasonalDecor

`<twig:SeasonalDecor>`: nothing for an unknown decor; otherwise a `div` of `data-slot` `seasonal-decor`, which takes no
room: the poppy, an `svg` of `data-slot` `seasonal-decor-poppy` fixed in a corner, for the decor `poppy`; the `template`
of its canvas, of `data-slot` `seasonal-decor-canvas`, and that of an egg, a button of `data-slot` `seasonal-decor-egg`;
the paragraph of `data-slot` `seasonal-decor-counter`, a polite live region; the button of `data-slot`
`seasonal-decor-close`, hidden until the controller shows it. Controller `seasonal-decor`: the action `close`, and a
click on each egg, which listens itself, the nests lying outside the controller; the events `seasonal-decor:closed`,
`seasonal-decor:found`, whose `detail` gives `found` and `total`, `seasonal-decor:hunted` and `seasonal-decor:code`; the
DOM event `celebrate` on the window when the last egg is found and when the code is typed. The pieces move for the
`duration` and fade over its last 1.5 seconds; a still picture where motion is reduced, by the system or by
`data-motion="reduce"` on an ancestor, or on a sober day; nothing where the person chose `data-celebrations="none"`, but
a sober decor. The closing and the eggs found are kept in the local storage under `phil-seasonal-decor:closed:<holiday>`
and `phil-seasonal-decor:eggs:<holiday>`.

| Prop | Default | |
|---|---|---|
| `decor` | `''` | What is drawn: `snow`, `hearts`, `clovers`, `eggs`, `bats`, `leaves`, `petals`, `lanterns`, `maple-leaves`, `fleurs-de-lis` or `poppy`; nothing for any other name |
| `holiday` | `''` | What the closing and the eggs found are remembered under, `seasonal_decor().id` as a rule; for the page alone without one |
| `sober` | `false` | A day of remembrance: a still picture, no hunt, no code; always for the poppy |
| `closeLabel` | `null` | The name of the button that closes it; `seasonal_decor.close` when null |
| `eggs` | `0` | How many eggs hide in the elements marked `data-egg-nest`, in the decor without one |
| `eggLabel` | `null` | The name of each egg; `seasonal_decor.egg` when null |
| `counter` | `null` | What the hunt says as each egg is found; `seasonal_decor.counter` when null |
| `hunted` | `null` | What is said, and celebrated, when the last egg is found; `seasonal_decor.hunted` when null |
| `code` | The Konami code | The keys of the secret code, separated by spaces, as `KeyboardEvent.key` names them; none when empty |
| `codeMessage` | `null` | What the `Celebration` of the page says when the code is typed; `seasonal_decor.code` when null |
| `codeEffect` | `fireworks` | The effect it plays then, and when the last egg is found |
| `duration` | `12000` | How long the decor moves, in milliseconds, kept by the controller between 2000 and 15000 |

| Twig function | |
|---|---|
| `seasonal_decor(at)` | The holiday a moment falls in, the time of the `clock` service without one (Symfony's `Clock::get()` without that service), a date or a text read in the time zone of `phil_ux_kit.seasonal.time_zone`: its `key`, `title`, `decor`, `sober`, `start` and `id`, the key and the first day; a sober holiday first, then the first of the list; null on a day of none, or while `phil_ux_kit.seasonal.enabled` is false, which it is by default |

## Podium

`<twig:Podium>`: a `div` of `data-slot` `podium`: the ordered list of `data-slot` `podium-places`, named by `label`, of
the first three of `places`, each a `podium-place` with its `data-place`, its name, `podium-name`, its score,
`podium-score`, when it has one, and its step, `podium-step`, hidden from screen readers; what follows, in its block
`content`; the paragraph of `data-slot` `podium-message`, a polite live region. Controller `podium`: the action `rise`;
`data-state` on the podium, `waiting`, then `rising`, then `risen` 1.2 seconds later for three places, the third rising
first; the event `podium:risen` and, with an `effect`, the DOM event `celebrate` on the window. Where motion is reduced,
by the system or by `data-motion="reduce"` on an ancestor, the places stand from the start.

| Prop | Default | |
|---|---|---|
| `places` | `[]` | The first three of the ranking, in their order, each a `name` and an optional `score`; any more left out |
| `label` | `null` | The name of the list, for screen readers; `podium.label` when null |
| `message` | `''` | What is said once they stand on their steps |
| `effect` | `''` | The effect the `Celebration` of the page plays once they stand; none when empty |
| `autoplay` | `true` | Whether they rise as soon as the podium comes into view; otherwise by the action `podium#rise` |

## ScratchCard

`<twig:ScratchCard>`: a `div` of `data-slot` `scratch-card`: the prize, in its block `content`, in a `div` of
`data-slot` `scratch-card-prize`; the `template` of its cover, a canvas of `data-slot` `scratch-card-cover`; the button
of `data-slot` `scratch-card-button`, hidden until the controller shows it; the paragraph of `data-slot`
`scratch-card-message`, a polite live region. Controller `scratch-card`: the actions `press`, `scratch` and `release` of
the pointer on the cover, and `reveal`; the event `scratch-card:revealed` and, with an `effect`, the DOM event
`celebrate` on the window. While it is covered, the prize is `aria-hidden` and `inert`; the share scratched away is
counted on a grid of 12 by 8 cells; once revealed, the cover fades in 300 milliseconds, at once where motion is reduced,
and the focus goes to the prize when it was on the button. The cover is painted in `--phil-color-neutral-fill-loud`.

| Prop | Default | |
|---|---|---|
| `label` | `null` | The words of the button that reveals the prize at once; `scratch_card.reveal` when null |
| `message` | `''` | What is said once the prize is revealed; its text when empty |
| `threshold` | `50` | The share of the cover, in percent, that reveals the prize once scratched away, kept between 10 and 90 |
| `effect` | `''` | The effect the `Celebration` of the page plays once the prize is revealed; none when empty |

## AnimatedButton

`<twig:AnimatedButton>`: a `button`, or an `a` with `href`, of class `isAnimatedButton`; no controller.

| Prop | Default | |
|---|---|---|
| `effect` | `shine` | How it moves |
| `href` | `null` | Where the link leads; a button when null |
| `type` | `button` | The type of the button |
| `loading` | `false` | Whether what it started is still running |

## Stepper

`<twig:Stepper>`: an `ol` of `data-slot` `stepper`, holding `<twig:Stepper:Item>`, an `li` of `data-slot`
`stepper-item`.

| Prop | Default | |
|---|---|---|
| `label` | `null` | What screen readers call the list of steps |

`<twig:Stepper:Item>`:

| Prop | Default | |
|---|---|---|
| `state` | `upcoming` | Where the process stands at this step |
| `href` | `null` | Where the step leads, when it can be gone back to |
| `doneLabel` | `null` | What screen readers read before the name of a finished step |

## ActivityCalendar

`<twig:ActivityCalendar>`: a `div` of `data-slot` `activity-calendar`, holding the `ol` of `data-slot`
`activity-calendar-days` and the legend.

| Prop | Default | |
|---|---|---|
| `days` | required | The days in order, each a map of `level`, from 0 to 4, and `label` |
| `label` | required | What screen readers call the calendar |
| `offset` | `0` | The empty cells before the first day, from 0 to 6, so that it sits on its weekday |
| `lessLabel` | `null` | The word at the low end of the legend, which needs both ends |
| `moreLabel` | `null` | The word at the high end of the legend, which needs both ends |

## Tree

`<twig:Tree>`: a `ul` of `data-slot` `tree`, holding `<twig:Tree:Item>`, an `li` of `data-slot` `tree-item`. Controller
`tree`: the actions `navigate` and `activate`, the targets `item`, `toggle` and `link`, the event `tree:select`, whose
`detail.value` is the value of the item.

| Prop | Default | |
|---|---|---|
| `label` | required | What screen readers call the tree |

`<twig:Tree:Item>`:

| Prop | Default | |
|---|---|---|
| `label` | required | The name of the item |
| `value` | `null` | What the event `tree:select` carries; the name when null |
| `branch` | `false` | Whether the item holds others, written as its content |
| `expanded` | `false` | Whether the branch shows what it holds at first |
| `selected` | `false` | Whether the item is the chosen one |
| `href` | `null` | Where the item leads |

## Rating

`<twig:Rating>`: a `fieldset` of radio buttons with a `name`, a `span` of `role="img"` without one, both of `data-slot`
`rating`; no controller.

| Prop | Default | |
|---|---|---|
| `label` | required | What is being rated |
| `name` | `null` | The name of the field; read-only when null |
| `value` | `0` | The value |
| `max` | `5` | How many stars, up to ten |
| `starLabel` | `null` | What screen readers read for a note, `{value}` and `{max}` replaced; `rating.star` when null |
| `clearLabel` | `null` | The choice of no star, which makes the note optional; none when null, or when a note is required |
| `required` | `false` | Whether a note has to be given; wins over `clearLabel` |
| `disabled` | `false` | Whether the note cannot be changed for now |

In a form, a note between two stars is kept as a choice of its own, in words, until a star is chosen. `required` wins
over `clearLabel`. Read-only, the stars are drawn to the nearest half, and the exact note is read.

## NumberInput

`<twig:NumberInput>`: a `div` of `data-slot` `number-input`. Controller `number-input`: the actions `decrement`,
`increment` and `refresh`. A button without a step left to give is `aria-disabled` and keeps the focus; both are
`disabled` with the field. With `step` `any`, each adds or takes one, up to the limit.

| Prop | Default | |
|---|---|---|
| `id` | `null` | The identifier of the field, for a `label` beside it; the `for` of a `Field` around it when null |
| `name` | `null` | The name of the field |
| `value` | `null` | The value |
| `min` | `null` | The lowest value |
| `max` | `null` | The highest value |
| `step` | `1` | The step, or `any` |
| `label` | `null` | What screen readers call the field, without a `label` beside it |
| `decrementLabel` | `null` | The name of the button that lowers the value; `number_input.decrement` when null |
| `incrementLabel` | `null` | The name of the button that raises the value; `number_input.increment` when null |
| `required` | `false` | Whether a value has to be given |
| `disabled` | `false` | Whether the field cannot be changed for now |

## FileInput

`<twig:FileInput>`: a `div` of `data-slot` `file-input`. Controller `file-input`: the actions `over`, `leave`, `drop`,
`list` and `clear`, the class `dragging`; each file it lists is a `li` of `data-slot` `file-input-item`. Its limits
serve the reader; the server validates what it receives.

| Prop | Default | |
|---|---|---|
| `name` | required | The name of the field |
| `label` | required | What the zone says |
| `hint` | `null` | A second line in the zone: the types and the size expected |
| `id` | `null` | The identifier of the field; the `for` of a `Field` around it when null |
| `accept` | `null` | The types taken, as the attribute `accept` writes them |
| `multiple` | `false` | Whether several files can be given |
| `maxSize` | `0` | The largest file taken, in bytes; 0 for no limit |
| `rejectedLabel` | `null` | What is said of the files left out, `{count}` replaced; `file_input.rejected` when null |
| `clearLabel` | `null` | The button that empties the field; `file_input.clear` when null |
| `required` | `false` | Whether a file has to be given |
| `disabled` | `false` | Whether the field cannot be changed for now |

## Tag

`<twig:Tag>`: a `span` of `data-slot` `tag`. Controller `tag`, when it is removable: the action `remove`, the event
`tag:remove`, which can be cancelled and whose `detail.name` is the value of the tag.

| Prop | Default | |
|---|---|---|
| `label` | required | What the tag says |
| `removable` | `false` | Whether it can be taken away |
| `name` | `null` | The name of a hidden field carrying the tag in a form |
| `value` | `null` | What the field and the event carry; the label when null |
| `removeLabel` | `null` | The name of the button, `{label}` replaced; `tag.remove` when null |

## RelativeTime

`<twig:RelativeTime>`: a `time` without a class, the moment written whole by ICU, then as the time from now by the
controller `relative-time`, on a single timer, set again when the page comes back. The date follows in hidden text, never
in a `title`. The words come from the core `relative_time_core.js`.

| Prop | Default | |
|---|---|---|
| `datetime` | `null` | The moment; nothing is written when null or empty |
| `dateStyle` | `medium` | How the server writes the date: `short`, `medium`, `long` or `full` |
| `timeStyle` | `short` | How the server writes the time: `none`, `short` or `medium` |
| `timezone` | `null` | The zone the server writes the moment in; that of Twig when null |
| `locale` | `null` | The language of the text, written in `lang`; that of the page when null |
| `length` | `long` | The length of the words |
| `limit` | `0` | How old a moment stays relative, in seconds; 0 for always |

## Link

`<twig:Link>`: an `a`, without a class in a sentence.

| Prop | Default | |
|---|---|---|
| `href` | required | The address the link leads to |
| `isInline` | `true` | Whether the link is part of a sentence, underlined; false for one that stands alone, of class `isStandalone` |
| `isExternal` | `false` | A new window, `rel="external noopener"`, and the hidden words `link.external` |
| `isWanted` | `false` | A page still to be written: the class `isWanted` and the hidden words `link.wanted` |

## Highlight

`<twig:Highlight>`: a text whose searched words are in `mark` elements, written by the filter `highlight_terms`. A
script does the same with `highlight()` of `highlight_core.js`, which gives parts of text, never HTML.

| Prop | Default | |
|---|---|---|
| `text` | `null` | The text, escaped; nothing is written when null or empty |
| `terms` | `null` | The words to mark, separated by spaces, or a list of words and phrases; case, accents and ligatures count for nothing |
| `isWholeWord` | `true` | Whether a term is only marked as a whole word |

## The filters of numbers and texts

Filters of the bundle, for what Twig and `twig/intl-extra` do not write. ICU writes them in the language given last, or
in that of the page; a missing value writes nothing.

| Filter | Example | |
|---|---|---|
| `signed` | `{{ -5\|signed }}`: `−5` | The sign always, the minus a true one, U+2212 |
| `value_change` | `{{ 12\|value_change(7) }}`: `12 ➜ 7 (−5)` | The arrow is read as a word, `value_change.becomes` |
| `number_compact` | `{{ 1234\|number_compact }}`: `1.2K` | The unit in an `abbr` that says it whole |
| `bytes` | `{{ 3400000\|bytes }}`: `3.4 MB` | Decimal units, a kilobyte being 1,000 bytes, in an `abbr` |
| `duration_long` | `{{ 5400\|duration_long }}`: `1 hr 30 min` | From seconds, up to days; a negative duration fails |
| `highlight_terms` | `{{ title\|highlight_terms(query) }}` | The text of `Highlight` |

## Time

`<twig:Time>`: a `time` without a class, dressed by the base of `phil/ux-css`, its text written by `format_datetime` of `twig/intl-extra`, its `datetime`
the instant with its offset, or the day for a date alone; nothing for a missing moment. With `isLocal`, controller
`time`, which writes the moment again once in the zone of the browser, through its core `time_core.js`. The zone and
the reader's time are said by the messages `time.zone` and `time.local` of the `phil_ux_kit` domain.

| Prop | Default | |
|---|---|---|
| `datetime` | `null` | The moment; nothing is written when null or empty |
| `dateStyle` | `medium` | `none`, `short`, `medium`, `long` or `full` |
| `timeStyle` | `none` | `none`, `short` or `medium` |
| `timezone` | `null` | The zone the server writes the moment in; that of Twig when null |
| `hasZone` | `false` | Whether the zone is named after the time |
| `zoneStyle` | `short` | `short` or `long` |
| `locale` | `null` | The language of the text, written in `lang`; that of the page when null |
| `isLocal` | `false` | Whether the controller writes the moment again in the zone of the browser |

## ProgressRing

`<twig:ProgressRing>`: a `div` of `role="progressbar"` and `data-slot` `progress-ring`; no controller.

| Prop | Default | |
|---|---|---|
| `label` | required | What is progressing |
| `value` | `null` | How far it is; not known when null |
| `max` | `100` | The value at the end |
| `text` | `null` | What the centre says instead of the percentage |

## Sparkline

`<twig:Sparkline>`: an `svg` of `role="img"` and `data-slot` `sparkline`, drawn by the server; nothing is written
without values. The last 365 values are kept.

| Prop | Default | |
|---|---|---|
| `values` | required | The values, oldest first |
| `label` | required | What the line says, read by screen readers |
| `width` | `96` | The width of the drawing |
| `height` | `24` | The height of the drawing |
| `area` | `false` | Whether the area under the line is filled |

## BeforeAfter

`<twig:BeforeAfter>`: a `div` of `data-slot` `before-after`, with the blocks `before` and `after`. Controller
`before-after`: the action `move`, the targets `range` and `before`.

| Prop | Default | |
|---|---|---|
| `label` | required | What the slider moves, read by screen readers |
| `position` | `50` | Where the cut starts, as a percentage |

## Chart

`<twig:Chart>`: a `figure` of `data-slot` `chart`, its caption, the drawing in SVG hidden from screen readers, a legend
when there are several series, and the table of the values. The scale is rounded to steps of 1, 2 or 5 times a power of
ten, four to six of them whatever the values; a missing value breaks the line, a value alone between two missing ones is
a dot. The last 366 labels and the first six series are kept. Each series takes a tone, `isPrimary`, `isInfo`,
`isSuccess`, `isWarning`, `isDanger` then `isNeutral`, and from the second on, its line a dash of its own.

| Prop | Default | |
|---|---|---|
| `label` | required | What the chart shows, its caption |
| `labels` | required | The labels along the horizontal axis, oldest first |
| `series` | required | The series, each a mapping of its `label` and its `values` |
| `type` | `'bar'` | `bar` or `line` |
| `width`, `height` | `640`, `320` | The size of the drawing, which shrinks to its box |
| `tableLabel` | `null` | The summary of a disclosure showing the table; without it, screen readers alone read it |

## ThemeSwitcher

`<twig:ThemeSwitcher>`: a `fieldset` of class `isThemeSwitcher` and `data-slot` `toggle-group`, hidden until its
controller runs, its legend read by screen readers alone and three `toggle` labels around their radio buttons, `light`,
`dark` and `system`, the last checked. Controller `theme-switcher`: the action `choose`, the targets `option`, the event
`theme-switcher:change`, whose `detail.theme` is the choice. The choice is kept in the `localStorage` of the browser
under `storageKey` and written on the root as `data-theme`, which phil-ux reads; `system` removes both, and the page
follows `prefers-color-scheme` again. A choice made in another tab follows, as does a storage emptied there. Where the storage is refused, the choice
holds for the page alone.

| Prop | Default | |
|---|---|---|
| `label` | `null` | What screen readers call the group; `theme_switcher.label` when null |
| `lightLabel` | `null` | The name of the light scheme; `theme_switcher.light` when null |
| `darkLabel` | `null` | The name of the dark scheme; `theme_switcher.dark` when null |
| `systemLabel` | `null` | The name of the scheme of the system; `theme_switcher.system` when null |
| `name` | `theme` | The name of the radio buttons, unique in the page |
| `storageKey` | `theme` | The key of the choice in the storage of the browser, the same as that of the script |
| `isScoped` | `false` | Whether it changes one part of the page, light or dark, and keeps nothing |
| `scope` | `null` | The id of that part; the rendering fails without it when scoped |
| `theme` | `light` | The scheme checked at first when scoped, `light` or `dark` |

With `isScoped`, there is no choice of the system, `data-theme` is written on the element of the page whose id is `scope`,
and the storage is neither read nor written. The event carries that id in `detail.scope`, which tells it apart from a
change of the whole page. The group stays hidden while the element is not in the page.

`<twig:ThemeSwitcher:Script>`, in the `head` before the stylesheets: a classic inline script, run before the first
paint, that writes the stored scheme on the root, so that the page never flashes in the other one. Its text never
changes: a Content Security Policy allows it by its hash, `'sha256-H4rtu+mjeozEL6qbMxmp6ImhtKrOXaaLCG7dH9fc88E='` in
`script-src`, or by the nonce of the request.

| Prop | Default | |
|---|---|---|
| `storageKey` | `theme` | The key of the choice in the storage of the browser, the same as that of the switcher |
| `nonce` | `null` | The nonce of the Content Security Policy of the request |

## Playground

`<twig:Playground>`: a form of the props the reader may change, over a `Preview`, whose content is the example rendered
with the choices. The form is sent by GET to `action`, a page that renders the same playground: with the controller, only
the scene and the code of that page replace those on the screen; without a script, a button opens it. The status says that
the example was updated, or that it could not be. Controller `playground`: the action `update`, the targets `form` and
`status`.

| Prop | Default | |
|---|---|---|
| `id` | `required` | A unique identifier, the same in the page of `action` |
| `title` | `required` | The title of the example, which names it |
| `action` | `required` | The URL, without a query, of the page that renders this playground with the choices, `props[name]` in its query |
| `controls` | `[]` | The controls, each a map of `name`, `type`, `bool` or `choice`, `values`, the texts of a choice, and `value`, the current one |
| `code` | `null` | The code of the example as chosen; none when null |
| `theme` | `light` | The scheme of the scene at first, `light` or `dark` |
| `level` | `3` | The level of the title, from 1 to 6 |
| `lang` | `null` | The language of the scene, where it is not that of the page |

A choice is a text of the reader: the page must keep the values it offers and ignore any other.

## Preview

`<twig:Preview>`: a `section` named by its title, `data-slot="preview"`, for the pages that show components. Its
content is the scene, in the scheme `theme`, which a scoped `ThemeSwitcher` changes apart from the page. `code` is
shown as text in a folded `Collapsible`, with a `CopyButton`; the filter `highlight` of `phil/highlight-bundle`
colours it where it is installed. With `src`, the scene is a page of the site in an `iframe`, whose width the reader
changes: three buttons, 320 pixels, 768 pixels and the full width, and a `separator` moved by the arrows, by Home and
End, or by dragging. Controller `preview`, with `src` alone: the actions `size`, `press`, `grab`, `drag`, `drop` and
`paint`, the targets `stage`, `frame`, `handle` and `sizes`.

| Prop | Default | |
|---|---|---|
| `id` | `required` | A unique identifier, valid in a CSS selector, which every other one of the example starts with |
| `title` | `required` | The title of the example, which names it and the frame |
| `code` | `null` | The code to show and to copy; none when null |
| `language` | `twig` | The language of the code, for its colours |
| `theme` | `light` | The scheme of the scene at first, `light` or `dark` |
| `isOpen` | `false` | Whether the code is unfolded at first |
| `level` | `3` | The level of the title, from 1 to 6 |
| `src` | `null` | The URL of a page of the site to show in a frame the reader resizes, in place of the content |
| `lang` | `null` | The language of the scene, where it is not that of the page |

The page of the frame must let the site frame it: `frame-ancestors 'self'`, or `X-Frame-Options: SAMEORIGIN`. The scheme
of the scene is written on its root when it comes from the same origin; a page from elsewhere keeps its own.

## StickyHeader

`<twig:StickyHeader>`: a `header` of class `isStickyHeader`, kept at the top of the screen while the page scrolls, its
block `content` holding the brand, the navigation and the actions. Controller `sticky-header`: it keeps
`--phil-sticky-header-size` on the root at the height of the header, which the scroll padding of the root reads, so
that a link to an anchor and the focus moved by the keyboard stop below the header (success criterion 2.4.11).
When the header grows over the element that has the focus, the page scrolls to show it. With
`hideOnScroll`, of class `hasHideOnScroll`, the header slides away while the reader scrolls down past it and comes
back when they scroll up or reach the top. Hidden, it is `inert` and marked `data-hidden`: its links cannot be reached
by the keyboard nor read by screen readers. It never slides away where motion is reduced, by the system or by
`data-motion="reduce"` on an ancestor, nor while it holds the focus.

| Prop | Default | |
|---|---|---|
| `hideOnScroll` | `false` | Whether it slides away while the reader scrolls down |
| `threshold` | `8` | How far the page scrolls, in CSS pixels, before the header slides away or back |

## Timeline

`<twig:Timeline>`: an `ol` of `data-slot` `timeline`, holding `<twig:Timeline:Item>`, an `li` of `data-slot`
`timeline-item`: its date, a `time` of `data-slot` `timeline-date`, then its block `content` in a `div` of `data-slot`
`timeline-content`. The entries keep the order they are given in; the line and the markers are drawn by the style sheet.

| Prop | Default | |
|---|---|---|
| `label` | `null` | What screen readers call the list of entries |

`<twig:Timeline:Item>`:

| Prop | Default | |
|---|---|---|
| `datetime` | required | The moment of the entry, a `DateTimeInterface` or a string the filter `date` reads |
| `format` | `Y-m-d` | The date written, in the format of the filter `date` |
| `dateLabel` | `null` | The date written instead, such as a season or a year |
| `allDay` | `true` | Whether the `datetime` of the `time` is the day alone, `Y-m-d`, rather than the moment with its offset |
