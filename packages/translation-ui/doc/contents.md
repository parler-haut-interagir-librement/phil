# Contents

## Give your contents

A content is a UJO document of your application. One `DocumentProvider` per kind of content lists them and finds them;
autoconfiguration registers it. Here, `ArticleRepository` and its articles are yours:

```php
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

final readonly class ArticleDocuments implements DocumentProvider
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    public function references(): iterable
    {
        foreach ($this->articles->ids() as $id) {
            yield 'article:'.$id;
        }
    }

    public function find(string $reference): ?SiteDocument
    {
        $article = str_starts_with($reference, 'article:') ? $this->articles->find(substr($reference, 8)) : null;

        return null === $article ? null : new SiteDocument(
            $reference,
            new SourceDocument($article->content(), LanguageTag::of('en'), $article->title()),
            isPublished: $article->isPublished(),
        );
    }
}
```

`references()` is read whole to number the pages of the lists, up to 10,000 contents: give the identifiers from one
light query. A reference is 1 to 255 letters, digits, `_`, `.`, `:` or `-`. A fourth argument of `SiteDocument`,
`languages`, limits the languages a content is published in.

## The pages

| Page | What it is for |
|---|---|
| Translations | Every content, with how far each language stands |
| A content | Its texts, one per line, up to three languages side by side |
| A text | The source, the translation, the other languages, the glossary, the memory and the checks |
| Preview | The content drawn with its translations, the text you came from highlighted, a link beside each text |
| To review | The texts waiting for someone in a language, from every content |
| Before publishing | The contents not wholly readable in a language |

Every page works without JavaScript.

## Where a text stands

| State | Meaning |
|---|---|
| Missing | No translation |
| Proposed | By the memory, a machine or a person, accepted by nobody |
| Source changed | The translation was written for an older source |
| Same as the source | The translation repeats the source, and nobody said it was on purpose |
| Same on purpose | A name, for instance: someone said so, or a reviewer approved it |
| Translated | Waiting for a reviewer |
| Reviewed | Approved |

A regional language that inherits from its parent, such as `fr-CA` from `fr`, shows what the public reads: the page says
*Read in French* where `fr-CA` has no translation of its own. The list *Read in another language* gathers these texts,
which no visitor can point out since the page looks complete.

## A text that moved

A translation is stored with the place of its text. When a paragraph is moved, or another one added before it, the pages
of this package find its translation again, but your public page shows the source until the content is prepared: its
stored texts are then put in their new places. The first text someone translates in that language prepares it.

When to prepare is up to your site:

- **as soon as the source is saved or published**, so that no visitor reads the old language where a translation exists.
  Call this from your application, one language at a time; it writes to the database:

  ```php
  use Phil\TranslationBundle\Application\Translations;
  use Phil\TranslationMemory\LanguageTag;
  use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

  function prepare(Translations $translations, SiteDocument $document): void
  {
      foreach (['fr', 'fr-CA'] as $language) {
          $translations->prepare($document->reference, $document->source->content, $document->source->language, LanguageTag::of($language));
      }
  }
  ```

- **by itself**, at the first translation: nothing to write, and the texts that moved are read in the source language
  until then.

## Two people at once

A form carries what the person was looking at. If the source or the translation changed since, nothing is saved: the
page answers 409, shows what the text says now, and keeps what the person wrote. *Approve* saves the text of the field
when it was corrected, then approves it.

## Before publishing

The report lists the contents that are not complete in a language, those only complete thanks to the parent language,
those that repeat their source, and those not meant for that language. A content written in the language, whatever its
region, is left out. It can be limited to the contents not published yet. It counts texts; it does not say whether a
law applies.

Ask it for one content, before your application publishes it:

```php
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

function missingInFrench(PublicationReport $report, SiteDocument $document): int
{
    return $report->line($document, LanguageTag::of('fr'))->missing ?? 0;
}
```
