<!-- phil-dev source-sha256=e63ef36f3e1c93e8f54dd0958eac7a6b26827f4cbc073687cc5a26f78c3d1977 -->
<!-- phil-dev source-sha256=0 -->
# phil/natural-dates

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/natural-dates/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/natural-dates)

**Lire les dates écrites en mots, en français et en anglais, et faire confirmer la lecture avant de l'enregistrer.**

phil/natural-dates est une bibliothèque PHP.

Un formulaire qui demande une date en mots reçoit « jeudi prochain 19 h », « next Thursday 7 pm », « au printemps »,
« la semaine du 16 novembre » ou « du 14 au 16 novembre ». Cette bibliothèque lit un tel texte à partir d'un moment de
référence et d'un fuseau que l'application lui donne, jamais de l'horloge du serveur, et rend une lecture : un début,
une fin et la précision du texte. Une date imprécise reste une période : « au printemps » va du 1er mars au 1er juin,
et non le 1er mars à minuit.

La lecture est redite à la personne sous forme de question, « Samedi 14 novembre, 19 h 00 ? », et n'est enregistrée
qu'une fois confirmée : la confirmation porte l'empreinte de la lecture montrée, et une lecture qui a changé entre-temps
est refusée. Un texte que la bibliothèque ne sait pas lire est refusé avec sa raison et le mot en cause, jamais deviné.

## État

| Partie | État |
|---|---|
| `DateReader` : un texte lu à partir d'un moment de référence, d'un fuseau et d'une langue explicites | Implémenté |
| Le français et l'anglais : jours, mois, nombres en lettres, heures, moments de la journée, saisons, décalages, intervalles | Implémenté |
| `Reading` : une date imprécise gardée comme une période, resserrée au jour ou à l'heure que la personne choisit | Implémenté |
| La question qui redit la lecture, et la confirmation qui vérifie son empreinte | Implémenté |
| `ConfirmedDate` : enregistrée comme un tableau et relue strictement | Implémenté |
| `Language` : une autre langue ajoutée par l'application | Implémenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | La lecture d'un texte, la période gardée, la question, la confirmation et l'enregistrement. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/natural-dates
```

```php
use Phil\NaturalDates\{DateReader, ReadingContext};

$timezone = new DateTimeZone('America/Toronto');
$context = new ReadingContext(new DateTimeImmutable('now', $timezone), $timezone, 'fr-CA');

$reading = new DateReader()->read('samedi prochain 19 h', $context);
$reading->question();       // "Samedi 14 novembre, 19 h 00 ?", shown to the person with the fingerprint below
$reading->fingerprint();    // sent back with their answer

$confirmed = $reading->confirm($fingerprintSentBack);
$confirmed->toArray();      // text, start, end, timezone, precision and interval, to store
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension `mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
