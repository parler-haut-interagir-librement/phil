# Pitfalls

What component kits often get wrong, why it costs a reader something, and what the kit does. A component of an
application, or a recipe changed after its installation, holds to the same rules. The numbers are those of the criteria
of [WCAG 2.2](https://www.w3.org/TR/WCAG22/).

## Behaviour

| Pitfall | Why | The rule of the kit |
|---|---|---|
| A menu or a panel that opens under the pointer alone | A keyboard and a finger have no hover; the panel covers what is being read (1.4.13, 2.1.1) | A click or a key opens it; the hover only ever adds to them |
| Something that opens because it took the focus | Moving through the page must change nothing (3.2.1) | The focus opens nothing but a tooltip |
| A page that changes, or a form that is sent, when an option is chosen | Reading the choices with the arrows chooses them (3.2.2) | Nothing changes without an explicit action |
| A slide show or a text that moves on its own | It takes the attention and leaves no time to read (2.2.2) | Never by default; always a pause button |
| A message that leaves after three seconds | Many readers have not reached it yet (2.2.1) | Five seconds at least, held under the pointer and the focus |
| An action that only a drag can do | Not every hand holds a drag (2.5.7) | A button or a key does the same |
| A shortcut of a single letter | Voice control writes letters (2.1.4) | Off by default, or with a modifier key |
| An input mask | It fights the paste, the correction and the screen reader | A plain field, a hint, and a check once it is sent |
| `window.confirm()`, or a deletion without a question | The words cannot say what is lost, nor name the buttons | `AlertDialog`, with a button that names the action |
| The focused element hidden or taken away | The focus falls back to the top of the page (2.4.3) | The focus goes to the message or to the neighbour |
| Virtual scrolling | The search of the browser and the counts of screen readers miss what is not in the page | Pages, or a button for more |

## Words and structure

| Pitfall | Why | The rule of the kit |
|---|---|---|
| `role="alert"` on every message | It interrupts the reader for a success, and says nothing of one rendered with the page (4.1.3) | The role follows the use: `status`, `alert`, or none |
| A live region that is full when the page loads | Nothing changes, so nothing is read | The region is there empty, then written |
| Colour alone, or a class alone, to tell a state | Not everyone sees it, and a screen reader has no word for it (1.4.1) | A word, visible or hidden, tells the state; a field in error carries `aria-invalid` |
| English words left in a template or in a controller | The page speaks two languages, one of them read with the wrong voice (3.1.2) | Every word comes from the `phil_ux_kit` catalogs; a controller receives its own as values |
| An `aria-label` that differs from the visible text | Voice control calls what it sees (2.5.3) | The visible text is the name |
| A `title` that repeats or replaces the text | No finger and no key shows it | Visible text, or hidden text for an icon |
| A `div` that is clicked, a link that acts, a button that goes elsewhere | It has neither the keys nor the role (2.1.1, 4.1.2) | A `button` acts, an `a` goes |
| An order on the screen that is not that of the source | The focus jumps and the reading is confused (1.3.2, 2.4.3) | The order of the source is the order of the page |
| The size of a heading that chooses its level | The outline of the page has holes (1.3.1) | The level is a prop, the size a class |
| A label that replaces the placeholder, inside the field | It is small when it is needed, and hides the hint | The label stays above the field |
| A number alone | “12 / 20” says neither what is counted nor whether it is good | Its label beside it, visible or hidden |

## Style

| Pitfall | Why | The rule of the kit |
|---|---|---|
| The focus ring removed | A keyboard is lost at once (2.4.7) | The ring stays, and appears without a transition |
| A height in pixels with what overflows hidden | Enlarged text is cut (1.4.4, 1.4.12) | A least height |
| An area that scrolls and takes no focus | The keyboard cannot scroll it (2.1.1) | `tabindex="0"`, a role and a name, as `ScrollArea` |
| Motion that ignores the settings of the reader | It makes some people ill (2.3.3) | Everything decorative stops under reduced motion |
| `<style>` or `style="…"` in a page | A strict content security policy refuses them | A class, or a property a controller writes |
| Icons as a font, or as an emoji inside a label | They are read aloud, or replaced by an empty square | An SVG, `aria-hidden`, beside the text |

## Untrusted HTML

- A core makes no HTML: it takes and gives plain values.
- A controller writes a text it received, from the server, from an event or from a field, with `textContent`, never as HTML.
- A message of a catalog or of a prop is text: a template escapes it, `|raw` only ever writes what Twig itself rendered.
- HTML a user wrote goes through a sanitizer on the server, before it reaches a component.

A test of the kit reads the scripts of the recipes and refuses `innerHTML` and its likes. `Playground` alone parses
HTML: a page of the same origin, whose template escaped every choice.
