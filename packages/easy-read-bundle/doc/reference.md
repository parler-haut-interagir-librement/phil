# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\EasyReadBundle\PhilEasyReadBundle` | The bundle: its configuration `phil_easy_read` and its services. |
| `Application\Exception\EasyReadBundleExceptionInterface` | Every exception the bundle throws of its own. |
| `Application\Exception\ValidationConflict` | A concurrent review validated another version of the same content item, level and locale first. |
| `Application\Exception\StoredVersionUnreadable` | A row of the tables holds a value the bundle never writes. |
| `Infrastructure\Doctrine\DbalEasyReadStore` | The store of `phil/easy-read` on Doctrine DBAL. |
| `Infrastructure\Doctrine\EasyReadTables` | The two tables under their prefix; `versions()`, `reviews()`, `slot()`, `configure()`, `write()`, `read()`. |
| `Infrastructure\Doctrine\EasyReadSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Form\DraftType` | The form of a new version: level, locale, audience, barriers and text. |
| `Infrastructure\Form\ReviseType` | The form of a new text. |
| `Infrastructure\Form\JustificationsType` | The form of a submission: one reason per rule that still finds something. |
| `Infrastructure\Form\ReviewType` | The form of a review: approved or not, and a comment. |
| `Infrastructure\Form\LinesTransformer` | A list of lines to and from the text of a textarea. |
| `Infrastructure\Form\FormErrors` | The errors of the forms, translated in the domain `phil_easy_read`. |
| `Infrastructure\Privacy\EasyReadPrivacy` | The export and the erasure of `phil/privacy-bundle`. |
| `Infrastructure\Twig\EasyReadExtension` | The Twig functions `phil_easy_read_current()` and `phil_easy_read_logo()`. |

## Services

| Service | Role |
|---|---|
| `Phil\EasyRead\EasyRead` | The service of the library, public, on the configured store, checker, clock and approvals of readers. |
| `Phil\EasyRead\Checker` | The checker, public, with the rules of the configuration. |
| `Phil\EasyRead\Contract\EasyReadStoreInterface` | An alias, public, of the Doctrine store, or of the store in memory. |
| `phil_easy_read.clock` | The clock of the service, `Symfony\Component\Clock\Clock`. |

## Templates and translations

| Name | Role |
|---|---|
| `@PhilEasyRead/version.html.twig` | A validated version beside its source; variables `version` and `heading`. |
| `phil_easy_read` | The translation domain of the forms and the template, in English and in French. |
