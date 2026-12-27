# Translate from the site

Import `config/page_mode.php`, then use *Show the links on the site* on the page of the translations. From then on, for
that person and that session only, a link follows each text of the site they may translate. It opens the page of that
text, which leads back to where they were.

The messages of the domains named in `phil_translation_ui.domains` are marked without a change to your templates. For
your contents, call `PageTranslations` where you called `Translations::translated()`:

```php
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\PageTranslations;
use Phil\Ujo\Document;

function articleInFrench(PageTranslations $translations, Document $source): Document
{
    return $translations->translated('article:42', $source, LanguageTag::of('fr'));
}
```

A visitor gets the same document as before. The reference is the one your `DocumentProvider` gives: the texts of a
content no provider knows, or read in its own language, have no link.

## How it works

Each text is drawn between invisible characters, replaced by links in the finished page. A text that cannot hold a link
— the alternative text of an image, the title of the page, an option of a list — is listed at the end of the page.
Beside a link or a button, the new link goes after it. A text written by a script has no link.

Load the style sheet of the package in the pages of the site too, or the links are drawn as plain links.

## Limits to know

- The mode acts on pages read in a browser: never on a form being sent, a request of a script, the pages of this
  package or a route declared `stateless`.
- To know whether the mode is on, a page with texts to translate opens the session of a visitor who already has one.
  Symfony then answers `private` to that visitor: a shared cache does not keep that answer.
- The marked page is never cached: it answers `no-store`. **A part of a page your application caches itself** — with the
  `cache` tag of Twig, for instance — could keep the invisible characters. They are removed from the pages of the
  other visitors, but for the translator, the links of that part would be missing or lead to another text. Skip your
  own cache when `PageMode::isOn()`.
- A PDF, a spreadsheet or an email made while such a page is drawn keeps the invisible characters. Make them
  elsewhere, or hide the links first.
- At most 5,000 texts are marked in a page.
