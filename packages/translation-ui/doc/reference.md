# Reference

Every public type of the package, with its role. The names start with `Phil\TranslationUi\`.

| Type | Role |
|---|---|
| `Application\Contract\DocumentProvider` | The contents of the application to translate |
| `Application\Contract\PageMode` | Whether the page being drawn shows its links to the translations |
| `Application\Event\SegmentChanged` | Dispatched after a text was changed from the pages |
| `Application\SiteDocuments` | Every content of the site; the `SourceDocuments` of `phil/translation-bundle` |
| `Application\SiteLanguages` | The languages the site is translated into |
| `Application\DocumentReader` | Reads a content in a language against its current source |
| `Application\SegmentEditor` | Changes a text, unless it changed since it was shown |
| `Application\ReviewQueue`, `QueuePage` | The texts waiting for someone in a language, page by page |
| `Application\PublicationReport`, `PublicationPage` | The contents not wholly readable in a language |
| `Application\MessageDocuments` | The messages of the site as documents, one per domain |
| `Application\MessageFiles`, `ImportedMessages`, `ExportedMessages` | The way between the catalogue files and the pages |
| `Application\PluralPreview` | What a plural message gives for chosen numbers |
| `Application\IcuPluralText` | The plurals of an ICU message, and its `#` with decimals |
| `Application\PageTranslations` | The translated contents of the public pages, marked for a translator |
| `Application\PageMarks`, `MarkedSegment`, `TextMarks` | The invisible marks of a page and the texts they stand for |
| `Domain\Enum\Standing` | Where a text stands |
| `Domain\Enum\QueueFilter` | The lists of the review queue |
| `Domain\Enum\SegmentAction` | What a form asks for |
| `Domain\Enum\PublicationState` | What the public reads of a content in a language |
| `Domain\Exception\TranslationUiException` | Any refusal of the package |
| `Domain\Exception\InvalidDocument` | A content or a language declared by the application cannot be used |
| `Domain\Exception\SegmentRefused` | A change that was not made, and what to tell the person |
| `Domain\ValueObject\SiteDocument` | A content, whether it is published, and its languages |
| `Domain\ValueObject\DocumentReading`, `SegmentView` | The texts of a content in a language, and the one the public really reads |
| `Domain\ValueObject\PublicationLine` | A line of the publication report |
| `Domain\ValueObject\PluralRow` | A line of the preview of the plurals |
| `Infrastructure\Cache\PageModeCache` | A cache a translator neither reads nor fills while the links are shown |
| `Infrastructure\Html\MarkedHtml` | Turns the marks of a page into links |
| `Infrastructure\Http\LocalPath` | A page of this site to go back to |
| `Infrastructure\Http\Routes` | The names of the routes |

## Commands

| Command | Role |
|---|---|
| `phil:translation-ui:import-messages <domain> <language>` | Reads the translations of the catalogue files |
| `phil:translation-ui:export-messages <domain> <language>` | Writes the translations into the catalogue files; `--format`, `--only-reviewed`, `--dry-run` |
