<!-- phil-dev source-sha256=ea1ddba1a8d8a2b3abd5e0a7470bf2b02b52067803a842329b23c394c9f9446f -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner et recevoir les enregistrements d'un site | Implémentez les ports de `phil/content-transfer` : `SourceSiteInterface`, `TargetSiteInterface` et `IdentityMapInterface`. |
| Montrer ce qu'une mise à jour change, et laisser tranquille ce qui ne change pas | Implémentez `Contract\CurrentContentsInterface` et passez-la à `ArchiveImporter`. |
| Dire quels enregistrements la personne qui importe peut associer | Implémentez `Contract\MatchPolicyInterface` et passez-la à `ArchiveImporter`. |
| Dire ce que contiennent les champs d'un type | Passez des `ContentModels` à l'écriture, à la lecture, à l'import et à `Revisions`. |
| Garder et purger des révisions | Implémentez `Revision\Contract\RevisionStoreInterface` et passez-la à `RevisionPurge`. |
| Accepter vos propres types de blocs | Passez votre `Ujo` à l'écriture, à la lecture et à `EditorialChanges`, et un `PlainText` qui les connaît à `MarkdownWriter`. |
| Lire autrement un fichier Markdown retouché | Passez un `MarkupReader` de `phil/markup` à `ArchiveReader`. |
| Borner une archive | Passez des `Limits` à l'écriture et à la lecture. |

## Implémenter les contenus actuels

`current()` donne les champs comme le site les exporterait, avec ses propres adresses, et les enregistrements vers
lesquels pointe le contenu, en `type:identifiant` du site cible. Donnez `null` pour les références quand vous ne les
connaissez pas : le contenu est alors toujours mis à jour, avec la liste de ses changements.

## Implémenter le magasin de révisions

`remove()` retire toutes les révisions ou aucune, dans une transaction, et refuse celle qui est devenue courante, publique
ou nommée depuis la lecture de l'historique : la vérification de la bibliothèque a lieu avant la transaction.
