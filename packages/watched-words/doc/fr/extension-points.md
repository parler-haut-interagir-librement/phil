<!-- phil-dev source-sha256=cc6083c62cba001f278ad7bccedeee9e17d525c284c24c02c0422d93b4466c54 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les entrées dans une table, un fichier ou une colonne de réglages | Construisez des valeurs `WatchedWord` à partir de vos lignes, ou employez `JsonCodec` pour une liste entière |
| Choisir les astuces à déjouer | Passez un `Evasion` à `WatchList` |
| Garder les mots innocents hors des correspondances de jokers et d'expressions régulières | Listez-les comme mots permis |
| Lire des textes plus longs, ou garder plus de correspondances | Passez `maxBytes` et `maxHits` à `Scanner` |
| Essayer une entrée avant de l'enregistrer | Appelez `Scanner::test()` |
| Produire le rendu du texte réécrit | Lisez `ScanResult::segments()` et échappez chaque segment pour votre sortie |
| Agir sur un texte | Lisez `outcome()`, `isFlagged()`, `tags()` et `hitsFor()`, puis retenez, refusez, avertissez ou étiquetez dans votre application |
| Ajouter une vérification que la liste ne peut exprimer (un nombre de liens, une langue, un classificateur) | Exécutez-la à côté du balayage et combinez les résultats |

## Ce qui est stable

- Les valeurs de `Action`, `PatternKind` et `Outcome`, aptes à des colonnes de base de données.
- La forme JSON de la version 1 de `JsonCodec` : une forme ultérieure prend une autre version.
- Le repliement des mots : le changer changerait les textes qu'attrape une liste existante, il ne change donc qu'avec
  une version mineure, dite dans le CHANGELOG.

## Exceptions

Chaque exception implémente `Exception\WatchedWordsExceptionInterface` :

- `Exception\InvalidInput` : une entrée hors des bornes, deux entrées de même identifiant, une liste trop longue, des
  limites hors des bornes, un texte qui n'est pas en UTF-8 ou trop long, un masque hors des bornes ; sa propriété
  `entry` nomme l'entrée fautive, quand il y en a une ;
- `Exception\InvalidEncoding` : une liste stockée que le codec refuse.
