<!-- phil-dev source-sha256=5663663ee6c715772eadfd571b14746c05f8970851994a205982d56deaa85255 -->
# Exceptions

Chaque exception de la bibliothèque implémente `Phil\AccessCodes\Exception\AccessCodesException`.

| Exception | Étend | Levée quand |
|---|---|---|
| `InvalidCode` | `InvalidArgumentException` | `CodeFormat::parse()` refuse un texte : trop long, mauvaise longueur, symbole étranger, mauvais symbole de contrôle. `redeem()` la transforme en `Unknown` |
| `InvalidConfiguration` | `InvalidArgumentException` | Une valeur avec laquelle la bibliothèque ne peut pas travailler : un alphabet, un format, une clé, un lot, une personne qui échange, un lien, un nom de table, un code stocké deux fois |
| `CodesAlreadyTaken` | `LogicException` | Les codes d'un lot créé sont demandés une seconde fois |
| `CodesNotWritten` | `RuntimeException` | `writeCsv()` n'a pas pu écrire chaque ligne dans le fichier ; le lot garde ses codes |
| `UnknownBatch` | `RuntimeException` | `batch()`, `counts()` ou `revoke()` nomme un lot que le magasin ne contient pas |

Aucun message ne répète un code ou une clé.
