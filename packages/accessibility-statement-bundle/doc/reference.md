# Reference

| Type | Role |
|---|---|
| `PhilAccessibilityStatementBundle` | The bundle and its configuration. |
| `Domain\Contract\StatementRepository` | The store of the versions. |
| `Domain\Contract\ReviewableStatements` | A store that records the review of a version it keeps: `review()`. |
| `Domain\Wording` | The wordings of the page and the standards each names: `framework()` gives the one shown, `refusal()` why a target does not go with it. |
| `Domain\Exception\StatementNotStored` | A version that could not be published or reviewed: the source is read only, the number is taken, or the store does not keep that version. |
| `Application\StatementRegenerator` | The next version from the version in force and the latest audit, shown or published. |
| `Application\Exception\NothingToRegenerate` | No statement or no audit to regenerate from. |
| `Application\StatementPublisher` | The draft of the next version, and its publication from a document. |
| `Application\StatementReviewer` | The review of a version kept by the `doctrine` source, now or at the moment given. |
| `Application\Exception\ReviewRefused` | A review not recorded: the statement comes from the configuration, or the moment is still to come. |
| `Application\Exception\PublicationRefused` | A document not published: unreadable, not going with the wording, not the next number, or not kept. |
| `Infrastructure\Config\ConfiguredStatements` | The statement of the configuration, read only. |
| `Infrastructure\Doctrine\DbalStatements` | The versions in `phil_accessibility_statement`, through DBAL. |
| `Infrastructure\Doctrine\StatementTables` | The table, added to a schema. |
| `Infrastructure\Doctrine\StatementSchemaListener` | Adds the table to the schema the ORM generates. |
| `Infrastructure\Audit\ReportDirectory` | The latest audit as a directory of JSON reports. |
| `Infrastructure\Http\StatementController` | The page: the version in force and each version. |
| `Infrastructure\Http\StatementAdminController` | The administration page, behind a role and a CSRF token. |
| `Infrastructure\LegalNotices\StatementFooterLink` | The statement among the legal links of `phil/legal-notices-bundle` |
| `Infrastructure\Twig\StatementExtension` | `phil_accessibility_statement_link()`, `phil_accessibility_statement_path()`, `phil_accessibility_kit()` and the `phil_accessibility_text` filter. |
| `Infrastructure\Twig\KitComponents` | The names under which the recipes of the kit are installed. |
| `Infrastructure\Console\RegenerateCommand` | `phil:accessibility-statement:generate`. |
| `Infrastructure\Console\ReviewCommand` | `phil:accessibility-statement:review`. |
| `Infrastructure\DependencyInjection\StatementServices` | The services of the configuration. |
| `Infrastructure\DependencyInjection\KitSubdirectoryPass` | Reads the components subdirectory of the Toolkit. |
