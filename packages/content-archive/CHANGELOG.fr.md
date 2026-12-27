<!-- phil-dev source-sha256=74bff9805423f1168fa79ba6d9b5947ece0b2badd75e454a6f3ffe84006bc539 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-archive` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Unreleased

La prochaine version est 0.1.0-alpha.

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
- `Revisions` : les sauvegardes identiques regroupées, un texte remis en place reconnu, et la relecture d'une révision par
  un lien.
- `RevisionPurge` : les vieux brouillons retirés après un aperçu, les repères gardés, et seul un texte compté dans le quota.
- La documentation dans `doc/`, avec son miroir français.
