<!-- phil-dev source-sha256=9f7a95282a74567404eac903c4bd2230b6b7de126cb2def419a6b091f24a5438 -->
<!-- phil-dev source-sha256=0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/natural-dates` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Corrigé

- Une lecture à la minute près finit une minute après son début autour d'un changement d'heure, quand l'horloge est dans
  un fuseau qui en a un : l'écart était d'une heure.

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `DateReader` : un texte d'au plus 200 caractères lu à partir d'un `ReadingContext`, son moment de référence, son
  fuseau, son étiquette de langue et sa `Preference` pour une date incomplète ; il ne lit aucune horloge.
- Le français et l'anglais (`Language\French`, `Language\English`) : les jours de la semaine, les mois et leurs
  abréviations, les nombres en lettres, les dates ISO 8601, les heures sur 24 heures ou avec a.m. et p.m., les moments
  de la journée, les saisons, « prochain », « dernier » et « ce », les décalages (« dans 3 jours », « two weeks ago »),
  le début, le milieu et la fin d'un mois, la semaine d'un jour, et les intervalles (« du 14 au 16 novembre », « from
  9 am to noon », « samedi de 22 h à 2 h »).
- `Reading` : le début, la fin exclusive et la `Precision` du texte ; une date imprécise reste une période, resserrée
  par `withDay()` et `withTime()` au jour ou à l'heure que la personne y choisit.
- La question qui redit une lecture, « Samedi 14 novembre, 19 h 00 ? », avec l'année seulement quand ce n'est pas
  celle de la référence.
- `Reading::fingerprint()` et `Reading::confirm()` : la lecture enregistrée seulement une fois que la personne a
  confirmé la lecture même qui lui a été montrée ; `ConfirmedDate`, enregistrée avec `toArray()` et relue strictement
  avec `fromArray()`.
- `Language` et `Word` : une autre langue passée à `DateReader` par l'application.
- `UnreadableDate` et `Problem` : un texte refusé avec sa raison et le mot en cause ; `ImpreciseDate`,
  `InvalidChoice`, `StaleConfirmation`, `InvalidStoredDate`, `UnsupportedLanguage` et `InvalidLanguage`, toutes des
  `NaturalDatesException`.
- La cible de fuzz `read`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
