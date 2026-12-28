<!-- phil-dev source-sha256=62877df1b406fcb0af25ea5936b2d44bf012ebf087b889b201bae7004de9b3cc -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms commencent par `Phil\TranslationUi\`.

| Type | Rôle |
|---|---|
| `Application\Contract\DocumentProvider` | Les contenus de l'application à traduire |
| `Application\Contract\PageMode` | Dit si la page en cours montre ses liens vers les traductions |
| `Application\Event\SegmentChanged` | Émis après le changement d'un texte depuis les pages |
| `Application\SiteDocuments` | Tous les contenus du site ; le `SourceDocuments` de `phil/translation-bundle` |
| `Application\SiteLanguages` | Les langues vers lesquelles le site est traduit |
| `Application\DocumentReader` | Lit un contenu dans une langue, face à sa source actuelle |
| `Application\SegmentEditor` | Change un texte, sauf s'il a changé depuis son affichage |
| `Application\ReviewQueue`, `QueuePage` | Les textes qui attendent quelqu'un dans une langue, page par page |
| `Application\PublicationReport`, `PublicationPage` | Les contenus qui ne se lisent pas en entier dans une langue |
| `Application\MessageDocuments` | Les messages du site comme documents, un par domaine |
| `Application\MessageFiles`, `ImportedMessages`, `ExportedMessages` | Le chemin entre les fichiers des catalogues et les pages |
| `Application\PluralPreview` | Ce qu'un message au pluriel donne pour des nombres choisis |
| `Application\IcuPluralText` | Les pluriels d'un message ICU, et son `#` avec des décimales |
| `Application\PageTranslations` | Les contenus traduits des pages publiques, marqués pour qui traduit |
| `Application\PageMarks`, `MarkedSegment`, `TextMarks` | Les marques invisibles d'une page et les textes qu'elles désignent |
| `Domain\Enum\Standing` | Où en est un texte |
| `Domain\Enum\QueueFilter` | Les listes de la file de relecture |
| `Domain\Enum\SegmentAction` | Ce qu'un formulaire demande |
| `Domain\Enum\PublicationState` | Ce que le public lit d'un contenu dans une langue |
| `Domain\Exception\TranslationUiException` | Tout refus du paquet |
| `Domain\Exception\InvalidDocument` | Un contenu ou une langue déclarés par l'application sont inutilisables |
| `Domain\Exception\SegmentRefused` | Un changement qui n'a pas été fait, et quoi dire à la personne |
| `Domain\ValueObject\SiteDocument` | Un contenu, s'il est publié, et ses langues |
| `Domain\ValueObject\DocumentReading`, `SegmentView` | Les textes d'un contenu dans une langue, et celui que le public lit vraiment |
| `Domain\ValueObject\PublicationLine` | Une ligne du rapport avant publication |
| `Domain\ValueObject\PluralRow` | Une ligne de l'aperçu des pluriels |
| `Infrastructure\Cache\PageModeCache` | Un cache que la personne qui traduit ne lit ni ne remplit pendant que les liens sont montrés |
| `Infrastructure\Html\MarkedHtml` | Change les marques d'une page en liens |
| `Infrastructure\Http\LocalPath` | Une page de ce site où revenir |
| `Infrastructure\Http\Routes` | Les noms des routes |

## Commandes

| Commande | Rôle |
|---|---|
| `phil:translation-ui:import-messages <domain> <language>` | Lit les traductions des fichiers de catalogue |
| `phil:translation-ui:export-messages <domain> <language>` | Écrit les traductions dans les fichiers de catalogue ; `--format`, `--only-reviewed`, `--dry-run` |
