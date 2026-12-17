<!-- phil-dev source-sha256=7a2946c75b4b84876e2f33f75e08da259a38316bf457048b8894ec4daf2010bc -->
# phil/timezone-display

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timezone-display/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timezone-display)

**Montrer à chaque visiteur une heure dans son fuseau, celle du lieu à côté pour un événement en personne.**

phil/timezone-display est une bibliothèque PHP, avec deux contrôleurs Stimulus.

Une partie qui commence à 19 h à Toronto commence à 1 h le lendemain à Paris. Cette bibliothèque écrit une heure sur
le serveur dans le fuseau qu'il connaît — celui du compte, sinon celui de l'événement, sinon celui du site — avec son
abréviation, dans un élément `<time>` dont le `datetime` est en UTC ; un contrôleur Stimulus la réécrit ensuite dans
le fuseau du navigateur avec `Intl`, comme le fait local_time de Basecamp. Aucune bibliothèque de dates n'est envoyée
au navigateur, et le fuseau n'est jamais deviné d'après l'adresse IP.

Pour un événement tenu dans un lieu, l'heure du lieu est celle qui compte : elle reste, et l'heure du visiteur
s'ajoute à côté seulement quand elle diffère — « 19 h à Toronto, 1 h chez vous ». Un événement en ligne est montré
dans le seul fuseau du visiteur.

Un compte sans fuseau se voit proposer celui du navigateur à sa première visite. Le navigateur le remplit dans la
proposition ; il n'atteint le serveur que dans le formulaire que le visiteur envoie pour accepter, et un visiteur qui
refuse n'est plus sollicité.

## État

| Partie | État |
|---|---|
| `DisplayTimeZone` : le fuseau du compte, sinon celui de l'événement, sinon celui du site | Implémenté |
| `LocalTimeFormatter` : une heure, l'abréviation et la ville de son fuseau, écrites par ICU, et les attributs de son `<time>` | Implémenté |
| `EventTime` et `Attendance` : l'heure du lieu d'abord pour un événement en personne, celle du visiteur à côté quand elle diffère | Implémenté |
| `ReportedTimeZone` et `TimeZoneOffer` : le fuseau du navigateur lu strictement, et enregistré seulement une fois accepté | Implémenté |
| Les contrôleurs Stimulus `local-time` et `browser-time-zone` | Implémenté |
| Un bundle Symfony : des fonctions Twig, le formulaire de la proposition et le fuseau du compte | Dans phil/timezone-display-bundle |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation et les contrôleurs. |
| [Utilisation](doc/fr/usage.md) | Le fuseau montré, l'élément `<time>`, les événements en personne et la proposition du fuseau du navigateur. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, les tests de ses scripts et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/timezone-display
```

```php
use Phil\TimezoneDisplay\{Attendance, DisplayTimeZone, EventTime, LocalTimeFormatter};

$zone = new DisplayTimeZone(new DateTimeZone('America/Toronto'))->resolve($account->timeZone(), $venueZone);
$start = new EventTime($game->startsAt(), $venueZone, Attendance::InPerson);

$time = new LocalTimeFormatter()->formatEvent($start, $zone, 'en_CA');
$time->shown->text;         // "Dec 11, 2026, 7:00 p.m.", in the venue's zone
$time->visitor?->text;      // "Dec 12, 2026, 1:00 a.m." for an account in Paris, null when its offset is the venue's
$time->attributes;          // the <time> element's datetime and controller attributes, to escape
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension `intl`. Les contrôleurs exigent Stimulus 3.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
