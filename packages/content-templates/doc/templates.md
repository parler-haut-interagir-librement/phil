# Writing and using templates

## Declaring a template

```php
$minutes = Template::of(
    id: 'minutes',
    label: 'Minutes',
    purpose: Purpose::Content,
    body: ['en' => $english, 'fr' => $french],
    fields: [
        Field::text('time', 'Time', required: true),
        Field::text('place', 'Place', 'Leave blank for a remote meeting'),
        Field::rows('decisions', 'Decisions', [
            Field::text('decision', 'Decision', required: true),
            Field::text('owner', 'Owner'),
            Field::text('due', 'Due date'),
        ]),
    ],
    scope: Scope::container('committee', 'board'),
    format: Format::Markdown,
    description: 'One per meeting of the board.',
    guides: ['Who was absent?', 'What changed since the last meeting?'],
);
```

| Part | Rule |
|---|---|
| `id` | 1 to 128 lower-case letters, digits, `-`, `_` or `.`. |
| `label`, `description` | 1 to 200 and 0 to 1 000 characters; shown side by side when a person picks a template. |
| `purpose` | `Content`, `SupportReply` or `ModerationReply`: a template is offered for its own purpose only. |
| `scope` | `Scope::global()` by default, offered everywhere, or `Scope::container($type, $id)`, offered there only. |
| `body` | One string for every locale, or 1 to 32 bodies by locale, the first used when no other fits; 64 KiB each. |
| `fields` | At most 64, of distinct names that are not those of variables. |
| `format` | `Markdown` by default, `Html`, `Text` or `Ujo`: how values are escaped, and for `Ujo` how the body is read. |
| `guides` | At most 20 guiding questions of 1 to 500 characters, shown while writing, never written. |
| `variables` | The variables a body may name, `Variables::standard()` by default. |

A text field holds up to 10 000 characters; its prompt, up to 500, says what to write and is never written into the
content. Rows hold 1 to 16 text columns and up to 500 rows. A required text field must not be blank, required rows need
one row, and a required column must not be blank in any row. All the blank required fields are reported at once by
`MissingFields`, as `time`, `decisions` and `decisions.2.owner`.

`Template::of()` checks the whole template: a body that does not follow the syntax, or names a field or variable the
template does not declare, throws `InvalidSyntax` with the line where it goes wrong; any other value out of its bounds
throws `InvalidTemplate`.

## The syntax

| Tag | Writes |
|---|---|
| `{{ name }}` | A field, a column of the rows being repeated, or a variable, escaped. |
| `{{#if name}}…{{else}}…{{/if}}` | Its content when the field holds a text that is not blank, or rows with one row at least; the `else` part otherwise. |
| `{{#unless name}}…{{/unless}}` | The opposite of `if`. |
| `{{#each rows}}…{{else}}…{{/each}}` | Its content once per row, in order; the `else` part when there is none. |
| `{{ "text" }}` | The text as it is, such as `{{ "{{" }}` for two braces. |

Names are 1 to 4 words of lower-case letters, digits and `_` joined by dots. Blocks nest 8 deep at most, and a body
holds 1 000 tags at most. There is no expression, no filter and no call: a template never runs code, and Twig typed in an
administration page is never read.

A block tag alone on its line takes the whole line with it. An optional bullet disappears with its line:

```text
- Time: {{ time }}
{{#if place}}
- Place: {{ place }}
{{/if}}
- Agenda: {{ agenda }}
```

gives three bullets when a place is given, and two, with no empty line, for a remote meeting. A table keeps one header
and repeats its row; wrapped in `{{#if decisions}}`, it disappears with its header when there is no decision, and the
text after it stays:

```text
{{#if decisions}}
| Decision | Owner | Due |
|---|---|---|
{{#each decisions}}
| {{ decision }} | {{ owner }} | {{ due }} |
{{/each}}
{{/if}}
Next meeting: {{ next }}
```

Inside `{{#each}}`, a name is first a column of the innermost rows that have it, then a field, then a variable. This is
decided from the declarations, never from the values: a column left blank writes nothing, and never the field or the
variable of the same name around it.

## Variables

The standard set holds `today` (`YYYY-MM-DD`) and `now` (`YYYY-MM-DD HH:MM`), written by the clock in the timezone of the
context, and `author.name` and `parent.title`, given by the application. A help desk declares what its replies may name:

```php
$variables = Variables::standard()->with('ticket.subject', 'The subject of the request');
```

A template names only the paths declared: `{{ author.email }}` is refused when only `author.name` is declared, so a
template never reaches a value the application did not offer. When the template is used, `Context::of()` gives the
values by path, and the timezone; a value the template does not name is never read, and a declared variable left out is
blank.

## Escaping

The body is written as it is; every value is escaped for the format of the template.

| Format | Values |
|---|---|
| `Markdown` | `\`, `` ` ``, `*`, `_`, `[`, `]`, `<`, `>`, `!`, `\|`, `~`, `&`, `{`, `}` and `@` escaped by a backslash, and `www\.`, `http\://`, `https\://` and `ftp\://` written so; a line starting with `#`, `-`, `+`, `=` or a number followed by `.` or `)` escaped too; indentation kept as non-breaking spaces, so a value never becomes a link — a bare address included —, an image, a heading, a list, a quote or a code block. |
| `Html` | `<`, `>`, `&` and quotes escaped; a byte that is not UTF-8 replaced. |
| `Ujo` | As in HTML: each value is the text of the inline HTML of a block. |
| `Text` | Written as they are, for a plain-text email or a notification. |

GFM links bare addresses — `www.example.com`, `https://example.com`, `ana@example.com` — in any text. A backslash
inside `www.`, after the scheme and before `@` breaks the match of `cmark-gfm` and of `league/commonmark` alike, and is
not written: a value shows the address as typed, never as a link.

## UJO templates

With `Format::Ujo`, a body is a UJO document, the JSON a block editor saves: `{"blocks": [...]}`, with an optional
`time` and `version`. Each text in the data of a block follows the syntax above, and a block may carry a `template`
tune that keeps it on a condition or repeats it:

```json
{"blocks": [
  {"id": "h", "type": "header", "data": {"text": "Minutes of {{ today }}", "level": 2}},
  {"id": "p", "type": "paragraph", "data": {"text": "Place: {{ place }}"}, "tunes": {"template": {"if": "place"}}},
  {"id": "d", "type": "toggle", "data": {"text": "<b>{{ decision }}</b>", "blocks": [
    {"id": "o", "type": "paragraph", "data": {"text": "By {{ owner }}"}, "tunes": {"template": {"if": "owner"}}}
  ]}, "tunes": {"template": {"each": "decisions"}}},
  {"id": "e", "type": "delimiter", "data": {}, "tunes": {"template": {"unless": "decisions"}}}
]}
```

| Tune | The block |
|---|---|
| `{"if": name}` | Written when the field holds a text that is not blank, or rows with one row at least. |
| `{"unless": name}` | Written otherwise. |
| `{"each": rows}` | Written once per row, nested blocks included; inside, a name is first a column of the row, as in `{{#each}}`. |

The filled document is JSON in the same form, without the `template` tune nor the save time: it is new content. A
repeated copy is named after its block, `-` and its row number, `d-1` and `d-2`, and its nested blocks likewise, `o-1`
and `o-2`, so the identifiers stay unique. For that, a body that repeats a block may hold no identifier ending in `-` and
digits, and an identifier keeps four characters of its 64 for each repetition around it.

Only a block in a list — the blocks of the document, the content of a column or a toggle — is kept on a condition or
repeated. Conditions and repetitions nest 8 deep, a document holds 10 000 blocks once filled, and its JSON 1 MiB. The
reader checks the structure as UJO does — identifiers, types, data and tunes, no other key —, not the shape of each
type: the application reads the filled document with `phil/ujo`, which does. Values are escaped as HTML everywhere, so
a field written in a plain-text part of a block, such as the code of a `code` block, shows its `&lt;` as typed. Tunes
are copied as written.

`InvalidSyntax` names the block of what goes wrong, and the line in its text, or line 1 for its structure.

## The library

`TemplateLibrary::offered()` lists the templates offered in a container: its own first, then the global ones, each group
by label, case ignored. `get()` and `use()` refuse, with `UnknownTemplate`, a template that serves another purpose or
belongs to another container: a canned reply of the billing queue is never sent from the access queue.

A container may have a default template — the page every new page of a book starts from —, and so may the global
scope. `setDefault()` accepts only a template offered there; `defaultFor()` gives the container's default, else the
global one, passing over a default no longer offered.

`use()` fills the template and gives `RenderedContent`: the text, the identifier of the template and the locale of the
body used. It is a copy: changing the template afterwards never changes what was written with it.

`TemplateRenderer::preview()` fills a template for a person who picks one: each text field written as its label between
brackets, each rows field as one row of its column labels, each variable the context leaves out as its path between
brackets, and `today` and `now` from the clock. In Markdown, `- Time: {{ time }}` previews as `- Time: \[Time\]`,
which reads `- Time: [Time]`.

## Canned replies

A help-desk reply is a template of purpose `SupportReply`, global or scoped to its queue; a moderation answer one of
purpose `ModerationReply`, scoped to a team or global. An adapter reads `offered()` for the queue of a request, or the
team of a moderator, and calls `use()` with the values it knows; the agent picks an identifier, never a template.
`phil/content-templates-bundle` holds the adapters of `phil/helpdesk-bundle` and `phil/moderation-bundle`.

## Inserting and replacing a section

`Insertion::Before`, `After` and `Replace` place the filled text in existing content, a blank line between the two;
empty content takes the template alone.

`MarkdownSections::preview()` shows what replacing a section would touch: the section starts at its heading and stops
before the next heading of the same level or higher, so its subheadings belong to it. In a guide where "Opening hours"
and "Access" are level-2 headings and "Saturday" and "Sunday" level-3 headings under the first, the preview of "Opening
hours" names Saturday and Sunday and stops before Access. `replace()` then keeps the heading, replaces its text with the
subheadings, and keeps Access and what follows. Only ATX headings outside fenced code blocks count, the first heading of
the text asked for is used, and the document holds 1 MiB at most.
