<!-- phil-dev source-sha256=724de57def0b1c603ffe5c44d3a9dc89fee02b21c67480e94f7a58863f608951 -->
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
  français.
- `Query::with()`, `Query::without()` et une requête réécrite en texte, pour les liens qui ajoutent ou retirent un
  filtre.
- La cible de fuzzing `search-query` : des octets quelconques, avec et sans étiquettes, et chaque requête réécrite puis
  relue.
