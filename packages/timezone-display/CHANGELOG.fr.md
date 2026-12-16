<!-- phil-dev source-sha256=30bf3d9f662ba2102fe93de58de26f18c7351059ce1a478c452fcc2d0b63f20c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/timezone-display` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `DisplayTimeZone` : le fuseau dans lequel le serveur écrit une heure, celui du compte, sinon celui de l'événement,
  sinon celui du site ; jamais deviné d'après l'adresse IP.
- `LocalTimeFormatter`, `DisplayedTime` et `FormattedTime` : une heure écrite par ICU, l'abréviation et la ville de son
  fuseau, l'instant en UTC et les attributs de l'élément `<time>` que le navigateur réécrit ; `FormatStyle` nomme les
  styles comme `Intl.DateTimeFormat`.
- `EventTime` et `Attendance` : pour un événement en personne, l'heure du lieu d'abord et celle du visiteur à côté
  seulement quand son décalage diffère à cet instant ; un événement en ligne dans le seul fuseau du visiteur.
- `ReportedTimeZone` : le fuseau que signale un navigateur, lu comme un nom IANA seulement.
- `TimeZoneOffer` : le fuseau du navigateur proposé à un compte qui n'en a pas et n'a pas refusé, et rendu pour être
  enregistré seulement une fois que le visiteur accepte.
- `TimezoneDisplayException` et `InvalidTimeZone`.
- Les contrôleurs Stimulus `local-time`, qui réécrit une heure dans le fuseau du navigateur avec `Intl`, et
  `browser-time-zone`, qui remplit le formulaire de la proposition ; leurs tests Node.
- La cible de fuzz `timezone-display-reported`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
