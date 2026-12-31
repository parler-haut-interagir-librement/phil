<!-- phil-dev source-sha256=ed6889c3f07146f08e100477d361e75492c0bec484957438fa474a201f6250f6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-archive` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `ArchiveWriter::unlistedFields()` et `IssueCode::UnlistedField` : les champs que les modèles ne nomment pas, signalés
  avant d'écrire l'archive, pour qu'une note interne ne sorte pas du site sans qu'on le voie. `write()` garde tous les
  champs, comme avant.

### Modifié

- Les dépendances de développement prennent `phil/share-links` 0.2, sa version de sécurité, et aucune plus ancienne.
- Refuse `phil/share-links` avant la 0.2, sa dernière version de sécurité, quand il est installé.

## 0.1.0-alpha - 2026-12-29

### Ajouté

- `ArchiveWriter` et `ArchiveReader` : une archive ZIP avec un manifeste, les champs et le document UJO de chaque élément,
  le même contenu en Markdown avec un en-tête YAML, les fichiers médias et un index, lue dans des limites et vérifiée
  fichier par fichier.
- `BodySource::EditedMarkdown` : les contenus dont une personne a retouché le fichier Markdown en sont lus, les autres de
  leur document UJO.
- `MarkdownWriter` : un document UJO en Markdown, ses caractères littéraux échappés, avec la liste de ce qui est simplifié.
- `ContentModels` : le titre, le corps, le parent, les métadonnées et les champs de service de chaque type.
- `ArchiveImporter` : un aperçu élément par élément, avec les changements qu'un lecteur voit, et `Matches` pour les auteurs
  et les éléments que l'archive ne contient pas.
- `Contract\MatchPolicyInterface` : l'application dit ce que la personne qui importe peut associer, à l'aperçu, puis de
  nouveau à l'import.
- `ArchivePreview::losingFormatting()` : les contenus qu'un import écrirait sans une partie de leur mise en forme, pour
  qu'une page demande une confirmation.
- Un élément en erreur retient les éléments placés sous lui, à toute profondeur : `Outcome::Held`, et
  `PreviewLine::$heldBy` nomme l'élément à corriger.
- `Revisions` : les sauvegardes identiques regroupées, un texte remis en place reconnu, et la relecture d'une révision par
  un lien.
- `RevisionPurge` : les vieux brouillons retirés après un aperçu, les repères gardés, et seul un texte compté dans le quota.
- La documentation dans `doc/`, avec son miroir français.

### Sécurité

- Le manifeste est refusé au-delà de 10 000 éléments, ou s'il nomme deux fois un élément ou un fichier de données, avant
  tout calcul d'empreinte.
- Écrire un champ fait de milliers de petits éléments prend un temps proportionnel à sa longueur.
- Une archive est refusée quand son JSON contient plus de valeurs que `Limits::$jsonValues`, avant d'être décodée.
- Une page associée est retenue une fois que le site a accepté sa mise à jour, et non plus avant.
