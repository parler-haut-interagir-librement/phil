<!-- phil-dev source-sha256=efb4f6bf6b41be067a69bbf5be5f462194aa5aab99f593435378fa6f6c774785 -->
# phil/accessibility-info

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/accessibility-info/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/accessibility-info)

**Publier ce qu'un lieu ou un événement offre en accessibilité : entrées mesurées, toilettes, soutiens sur demande,
sorties d'urgence, contact et interruptions, vérifiés d'après CAN-ASC-5.2.1.**

phil/accessibility-info est une bibliothèque PHP.

Avant de venir, une personne qui se déplace en fauteuil roulant, qui est sourde, aveugle ou qui évite les foules veut
savoir à quoi ressemble le lieu et quoi demander. La bibliothèque garde ces renseignements pour un lieu ou un
événement, et les vérifie d'après ce que [CAN-ASC-5.2.1:2026, Prestation de services accessible](https://accessible.canada.ca/creating-accessibility-standards/summary-can-asc-5212026-accessible-service-delivery)
demande à un fournisseur de services de publier.

Les entrées et les toilettes sont mesurées plutôt que jugées : les marches, la hauteur d'une marche, la largeur libre
d'une porte, une rampe, une porte automatique. Chaque visiteur décide d'après elles si le lieu lui convient, et un
résumé aux trois valeurs d'OpenStreetMap — oui, limité, non — se tient à côté. Les soutiens offerts — langue des
signes, sous-titrage, salle calme, aire de soulagement pour les chiens d'assistance — sont toujours là ou donnés sur
demande, avec le nombre de jours de préavis pour les demander.

La norme demande aussi un plan et une description de l'aménagement, des photos avec leur description, les sorties
d'urgence, le type d'alarme incendie et les ascenseurs, un contact pour les questions et les demandes
d'accommodement, l'entrée gratuite des personnes de soutien, l'accueil des chiens d'assistance, les étapes suivies
quand un élément est hors service, et une façon de donner son avis. Chaque morceau peut manquer pendant qu'on le
rassemble : `gaps()` nomme ce qui reste à publier, avec l'article qui le demande. Un avis d'interruption ne s'écrit
pas sans sa fin estimée, ses solutions de rechange et un contact.

La bibliothèque ne garde aucun état et ne lit pas l'horloge : l'application range les renseignements, en JSON, et lui
donne l'heure.

## État

| Partie | État |
|---|---|
| `AccessibilityInfo` : les renseignements d'un lieu ou d'un événement, toujours valides ; ses changements | Implémenté |
| `Entrance` et `Toilet` : mesurées, avec le résumé dans `Level` | Implémenté |
| `Offer`, `Feature` et `Availability` : les soutiens, toujours là ou sur demande, avec préavis | Implémenté |
| `Photo`, `Sensory`, `Contact`, `Consultation` et `ServiceDogs` | Implémenté |
| `Disruption` : un avis avec sa fin estimée, ses solutions de rechange et son contact ; les avis en cours | Implémenté |
| `Gap` : ce que CAN-ASC-5.2.1 demande de publier qui manque encore, avec son article | Implémenté |
| La réponse aux besoins d'un visiteur (`View\Answer`) | Implémenté |
| Les valeurs `amenityFeature` de schema.org (`View\SchemaOrg`) | Implémenté |
| `AccessibilityInfoJson` : la forme rangée, stricte, chaque erreur avec sa place | Implémenté |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | Décrire un lieu, trouver les manques, annoncer une interruption, répondre aux besoins et ranger les renseignements. |
| [CAN-ASC-5.2.1](doc/fr/standard.md) | Ce que la norme demande de publier, et où la bibliothèque garde chaque morceau. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/accessibility-info
```

```php
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Subject;

$info = AccessibilityInfo::of(Subject::Venue, 'Centre des congrès', Level::Yes)
    ->withEntrance(Entrance::of('main', 'Main entrance, rue Saint-Denis', main: true, doorWidthMm: 900, automaticDoor: true));

$info->stepFreeEntrances(); // the main entrance
$info->gaps();              // Gap::Map, Gap::Layout, Gap::Photos, Gap::EmergencyExits…
```

## Prérequis

PHP 8.5 ou plus récent, avec les extensions filter et mbstring.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
