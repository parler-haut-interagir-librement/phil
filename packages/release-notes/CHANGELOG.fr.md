<!-- phil-dev source-sha256=e3d49d57d46f5e456dafb124ad8665ab7f583c7858a0d2f6bb123eea05300b48 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/release-notes` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Accepte `phil/migration` 0.2 en plus de 0.1.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- Composer refuse les versions qui ont une vulnérabilité connue par `config.policy`, à la place de
  `roave/security-advisories`, qui ne s'installe plus sur une version de PHP sous son plancher de sécurité.
- `Feed\ReleaseNotesFeed`, avec `phil/feed-bundle`, suggéré : les notes d'une langue pour les membres comme flux
  Atom, RSS et JSON, la plus récente d'abord et en pages ; chaque entrée une note de sa catégorie, au fragment
  `#note-<id>` de la page du canal.
- `RecordingPublisher`, l'éditeur de l'annonceur de `phil/migration` qui garde, pour chaque transport enregistré et sa
  langue, les éléments de liste de chaque message comme notes, titres et lignes vides laissés de côté, et transmet les
  messages des autres transports à l'éditeur qu'il enveloppe ; un élément qui n'est pas une note fait échouer le message
  une fois les autres gardés.
- `NoteLine` : un élément de liste Markdown, précédé au besoin de sa catégorie, `[new]`, `[improved]` ou `[fixed]`, et
  de son public, `[admins]` ou `[members]`, chacune une fois dans un ordre ou l'autre ; un texte de 1 à
  1 000 caractères sur une ligne, sans caractère de contrôle ni caractère qui renverse le sens du texte ; `parse()` le lit strictement, `toLine()` le réécrit.
- `ReleaseNote` : une note gardée, sa langue et son moment en UTC, avec un identifiant tiré de sa langue, de sa
  catégorie, de son public, de son texte et de son jour, pour que la même note annoncée deux fois le même jour soit
  gardée une fois.
- `WhatsNew`, le service du panneau : `latest()` donne les notes d'une langue pour un lecteur, les plus récentes
  d'abord, 20 par défaut et 100 au plus ; `unread()` compte celles annoncées depuis la dernière lecture du membre ;
  `markAllRead()`.
- `Audience` : un administrateur lit aussi les notes des membres.
- `Changelog::section()` : une section à la manière de Keep a Changelog, groupée par catégorie, ses titres et son
  niveau choisis par l'application.
- `Contract\ReleaseNotesStore` et `Contract\ReadMarkers`, avec leurs implémentations en mémoire.
- La cible de fuzz `release-note-line` et le banc `ReleaseNotesBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
