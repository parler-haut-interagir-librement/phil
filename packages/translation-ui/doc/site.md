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
- The marked page is never cached: it answers `no-store`. The fragments of the `cache` tag of Twig are drawn again for
  the translator, neither read from the cache nor written to it; a page made of such fragments opens the session of a
  visitor who has one, too.
- **Another cache of your application**, called from a controller for instance, must do the same. Give it
  `PageModeCache`, as below, or skip it when `PageMode::isOn()`. Otherwise the links of what it keeps would be missing
  or lead to another text; the other visitors never see them.
- A PDF, a spreadsheet or an email made while such a page is drawn keeps the invisible characters. Make them
  elsewhere, or hide the links first. So does an event stream (`text/event-stream`), sent as it is so that no event
  waits.
- At most 5,000 texts are marked in a page.
- A message that is itself an address, such as `https://example.org/fr`, is not marked and has no link: whatever draws it
  must be able to check it. Translate it from the list of the messages.
- An address in which someone wrote one of these invisible characters is not made whole when they are removed: U+FFFD
  takes their place, and the address leads nowhere. More than sixteen of them in a row leave U+FFFD in any text.

## Your own cache

```yaml
# config/services.yaml
services:
    app.page_cache:
        class: Phil\TranslationUi\Infrastructure\Cache\PageModeCache
        arguments:
            - '@cache.app.taggable'
            - '@Phil\TranslationUi\Application\Contract\PageMode'
```

What a controller gets from it is computed for a translator who turned the mode on, and kept for everybody else.
