<!-- phil-dev source-sha256=8f29cc8f070ccd14678943ce59c94533846f9b106c2c784ad83eb5c4b55f7339 -->
# Référence

Chaque type public du paquet, avec son rôle. Les types sous `Internal` ne font pas partie de l'API.

| Type | Rôle |
|---|---|
| `ArchiveWriter` | Écrit un paquet de `phil/content-transfer` en archive. |
| `ArchiveExport` | Les octets d'une archive, et les constats sur ses éléments. |
| `ArchiveReader` | Lit une archive sans confiance. |
| `ReadArchive` | Le paquet que contient une archive, et les constats. |
| `BodySource` | La copie que la lecture croit : `Document` ou `EditedMarkdown`. |
| `Limits` | Ce qu'une archive peut contenir. |
| `Issue`, `IssueCode` | Ce qu'il faut dire d'un élément, et pourquoi ; `blocks()` dit s'il reste dehors. |
| `ContentModels`, `ContentModel` | Comment lire les éléments de chaque type. |
| `FieldRule`, `FieldType` | Ce que contient un champ. |
| `ContentTree` | Les éléments d'un paquet sous leurs parents. |
| `EditorialChanges` | Ce qu'un lecteur voit changer entre deux versions. |
| `FieldChange`, `ChangeKind` | Un champ qui se lit autrement, avec ses deux valeurs. |
| `ArchiveImporter` | Montre l'aperçu d'une archive sur le site cible, puis l'importe. |
| `ArchivePreview`, `PreviewLine` | Ce qu'un import ferait, une ligne par élément. |
| `Outcome` | Ce que devient un élément. |
| `Matches` | Les enregistrements du site cible choisis pour des éléments de l'archive. |
| `Contract\CurrentContentsInterface`, `CurrentContent` | Les contenus du site cible tels qu'ils sont. |
| `Contract\MatchPolicyInterface` | Ce que la personne qui importe peut associer. |
| `Markdown\MarkdownWriter`, `Markdown\MarkdownText` | Un document UJO écrit en Markdown, et ce qu'il simplifie. |
| `Revision\Revision`, `Revision\RevisionHistory` | Les versions enregistrées d'un contenu. |
| `Revision\Revisions` | Lit un historique : groupes, retours au texte courant, relecture d'une révision. |
| `Revision\RevisionGroup` | Des sauvegardes qui se suivent sans changement éditorial. |
| `Revision\RevisionMatch` | Une ancienne révision dont le texte est redevenu courant. |
| `Revision\RevisionRef`, `Revision\Review` | La révision que vise un lien, et ce qui a changé depuis. |
| `Revision\RevisionPurge` | Montre l'aperçu d'une purge des vieux brouillons, puis l'exécute. |
| `Revision\PurgePlan`, `Revision\PurgeDecision`, `Revision\PurgeReason` | Ce qu'une purge fait de chaque révision, et pourquoi. |
| `Revision\Contract\RevisionStoreInterface` | L'endroit où l'application garde ses révisions. |
| `Exception\ContentArchiveExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidArchive` | Une archive qui ne peut pas être écrite, ou que la bibliothèque ne lit pas. |
| `Exception\InvalidConfiguration` | Une valeur donnée par l'application que la bibliothèque n'accepte pas. |
| `Exception\StalePurge` | L'historique a changé depuis l'aperçu d'une purge. |
