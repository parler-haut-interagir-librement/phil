# Twig and the glossary page

With TwigBundle installed, the bundle adds a filter and functions. The locale is the request's, which Symfony sets on
each request; a call may name another one, and the glossary when it is not the default one.

| Name | Gives |
|---|---|
| `text\|glossary_link(glossary = null, locale = null, except = [])` | The HTML text with its terms linked. A text not marked safe is escaped first, so `{{ comment.body\|glossary_link }}` is safe; Markdown already rendered, marked safe, is read as HTML. |
| `glossary_term(slug, text = null, glossary = null, locale = null)` | The mark of one term around the text given or its label — the explicit link of a template, even for a term that does not link on its own. A slug the glossary lacks gives the text, escaped. |
| `glossary_entries(glossary = null, locale = null)` | The entries, in alphabetical order, for a page of the application's own. |
| `glossary_url(entry, glossary = null, locale = null)` | The address of a term, or null. |
| `glossary_page(glossary = null, locale = null, context = {})` | The glossary page, rendered by `@PhilGlossary/glossary.html.twig`. |
| `glossary_json_ld(name, url = null, glossary = null, locale = null)` | The schema.org `DefinedTermSet` of the glossary, as JSON-LD. |

```twig
<article>{{ article.html|raw|glossary_link }}</article>

<p>See {{ glossary_term('isbn', 'the book number') }}.</p>
```

## The page template

`@PhilGlossary/glossary.html.twig` renders a `<section class="glossary">` in the language of the glossary, with a
heading when the context gives a `title`, and a definition list: each term under an anchor named by its slug, its label
in `<dfn>` — inside an `<abbr>` holding its expansion when it has one —, its other spellings, and its definition, its
line breaks kept and the other terms it names linked.

```twig
{{ glossary_page(context: {title: 'Glossaire'}) }}
```

The application overrides the template like any bundle template, in
`templates/bundles/PhilGlossaryBundle/glossary.html.twig`, or writes its own with `glossary_entries()`.

## JSON-LD

`glossary_json_ld()` describes the page for search engines: a `DefinedTermSet` named as given, its language, and its
terms as `DefinedTerm`s with their name, other names, expansion, description, slug as `termCode` and address as `@id`.
The JSON escapes `<`, `>`, `&` and quotes, so that it is safe inside the script element:

```twig
<script type="application/ld+json">{{ glossary_json_ld('Glossary', url('app_glossary')) }}</script>
```
