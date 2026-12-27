<!-- phil-dev source-sha256=2e9912ab5b2999d5630b8113340c87efa583f0d972eff4fcad700a0793fc07e4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/search-query` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Unreleased

La prochaine version est 0.1.0-alpha.

### Ajouté

- `QueryParser` : les mots, les phrases, les exclusions et les filtres d'un texte tapé, dans les bornes de
  `ParserLimits`. Aucun texte ne lance d'exception : ce qui ne peut pas être lu est laissé de côté, et le reste est
  gardé.
- `Syntax` et `Field` : les champs qu'une application déclare, de six sortes (texte, choix, oui ou non, nombre, date,
  chemin), avec des noms et des graphies en plusieurs langues, et des options données une seule fois.
- `Query::selection()` : toutes ces valeurs, au moins une de celles-là, aucune des autres, pour chaque champ.
- Les étiquettes entre crochets, éteintes par défaut : `[draft]`, `[status=ready]`, `[level>5]`.
- `Problem` : ce qui n'a pas pu être lu, sa place en caractères et en unités UTF-16, et son message en anglais et en
  français. Une requête en a au plus 20, et les cinq premiers noms inconnus sont comparés aux champs pour en suggérer
  un.
- `Query::with()`, `Query::without()` et une requête réécrite en texte, pour les liens qui ajoutent ou retirent un
  filtre.
- Les accents écrits en un ou en deux points de code sont les mêmes (NFC), dans le texte tapé comme dans les noms et les
  choix déclarés, avec `symfony/polyfill-intl-normalizer`. La place d'un problème reste celle du texte tapé.
- La cible de fuzzing `search-query` : des octets quelconques, avec et sans étiquettes, des accents composés ou non, et
  chaque requête réécrite puis relue.
