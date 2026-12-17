# phil/content-templates

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-templates/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-templates)

**Start new content from a template, or answer from a canned reply: fields with prompts, safe date and author
variables, optional paragraphs, repeated rows, never code.**

phil/content-templates gives the people who write a starting point: the outline of a meeting's minutes, the page every
new page of a book starts from, the reply a help-desk agent sends for a refund, the message a moderator leaves when a
post is removed. A **template** has a purpose — new content, a help-desk reply or a moderation reply —, a scope — global,
or one container the application names, such as a book, a space or a queue —, a body in one or more locales, and the
**fields** the person fills, each with a **prompt** that says what to write. Guiding questions may help while writing;
they are never written into the content.

A body uses a closed syntax: `{{ field }}`, the variables the template declares — `{{ today }}`, `{{ now }}`,
`{{ author.name }}`, `{{ parent.title }}` by default —, `{{#if field}}` for an optional paragraph, which takes its line
with it so no empty bullet is left behind, and `{{#each rows}}` for a table row repeated for each decision of a meeting.
Nothing else: no expression, no filter, no code. Every value is **escaped** for the format of the template — Markdown,
HTML, plain text or a UJO document of blocks, whose blocks may be kept on a condition or repeated for each row —, so a
name never becomes a link or a script; the body itself, written by the people who manage the templates, is not.

A template is checked whole when it is built: its bodies follow the syntax and name only its fields and declared
variables, so what is stored is always usable. Using it gives a **copy** of the filled text, which keeps no link to the
template. The copy goes before, after or in place of existing content, or replaces one section of a Markdown document
after a preview that names the subsections it touches.

It is a plain PHP library on `psr/clock`. The adapters that offer its replies in `phil/helpdesk-bundle` and
`phil/moderation-bundle` belong to `phil/content-templates-bundle`.

## Status

| Part | State |
|---|---|
| Templates by purpose and scope, bodies by locale with a fallback, fields with prompts, guiding questions | Implemented and tested |
| The closed syntax: values, `if`, `unless`, `each`, `else`, quoted text; block lines removed with their tag | Implemented and tested |
| A closed set of variables, `today` and `now` from the clock in the timezone of the context | Implemented and tested |
| Values escaped for Markdown, bare addresses included, HTML or plain text; required fields named together when blank | Implemented and tested |
| UJO templates: texts of the blocks filled, a block kept on a condition or repeated for each row | Implemented and tested |
| A preview of a template, fields written as their labels | Implemented and tested |
| The library: the container's templates then the global ones, defaults per container, canned replies per queue | Implemented and tested |
| Insertion before, after or in place; replacement of a Markdown section with its preview | Implemented and tested |
| In-memory store; a Doctrine store and the page that picks a template in `phil/content-templates-bundle` | Implemented and tested |
| An editor of templates, a structure locked to its texts, templates repeated by `phil/recurrence` | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the services. |
| [Writing and using templates](doc/templates.md) | Declaring a template, the syntax, variables, escaping, the library, inserting, sections. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets, and how to test code that uses templates. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/content-templates
```

```php
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Symfony\Component\Clock\NativeClock;

$billing = Scope::container('queue', 'billing');
$library = new TemplateLibrary(new InMemoryTemplateStore(
    Template::of(
        id: 'refund-sent',
        label: 'Refund sent',
        purpose: Purpose::SupportReply,
        body: ['en' => 'Hello {{ author.name }}, the refund of {{ amount }} is on its way.', 'fr' => 'Bonjour {{ author.name }}, le remboursement de {{ amount }} est en route.'],
        fields: [Field::text('amount', 'Amount', 'With its currency', required: true)],
        scope: $billing,
    ),
), new TemplateRenderer(new NativeClock()));

$library->offered(Purpose::SupportReply, $billing);  // [refund-sent, then the global replies]
$reply = $library->use('refund-sent', Purpose::SupportReply, $billing, ['amount' => '12 $'], Context::of(['author.name' => 'Ana']), 'fr_CA');
$reply->text; // "Bonjour Ana, le remboursement de 12 $ est en route."
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, and `psr/clock`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
