<!-- phil-dev source-sha256=10cb8aedf31b9f0287ecf0af1149e6234893a9fd475ea861d9c4ca4ca3b8bb76 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-info` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `Gap::reference()` : le paragraphe et l'élément de CAN-ASC-5.2.1:2026 qui demandent le morceau, comme `13.2 a) i`,
  lus dans le texte intégral de la norme ; la page de la norme donne chaque renvoi.

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `AccessibilityInfo` : les renseignements d'un lieu ou d'un événement, modelés d'après ce que CAN-ASC-5.2.1:2026
  demande de publier, toujours valides — chaque identifiant une fois, 50 photos, 50 entrées, 100 toilettes et 100
  interruptions au plus, une offre par élément — ; chaque morceau ajouté, remplacé ou retiré par son identifiant,
  chaque changement par les mêmes règles.
- `Entrance` et `Toilet` : mesurées en millimètres — marches, hauteur de marche, largeur libre de porte — plutôt que
  jugées, avec le résumé fauteuil roulant dans `Level` (oui, limité, non d'OpenStreetMap) et `stepFreeEntrances()`.
- `Offer`, `Feature` et `Availability` : 21 soutiens et installations, toujours là ou sur demande avec jusqu'à 90
  jours de préavis.
- `Photo`, toujours avec sa description ; `Sensory` ; `Contact`, joint par courriel ou par téléphone ;
  `Consultation` ; `ServiceDogs`, admis, ou restreints avec la solution de rechange offerte.
- `Disruption` : un avis avec sa fin estimée, ses solutions de rechange et son contact, tous exigés (article 11) ;
  `currentDisruptions()`, le plus proche d'abord.
- `Gap` et `gaps()` : les 14 morceaux que la norme demande de publier et qui manquent encore, chacun avec son
  article ; `isComplete()`.
- `answer()` et `View\Answer` : ce que disent les renseignements de chaque besoin que nomme un visiteur, et s'il est à
  arranger.
- `View\SchemaOrg` : les valeurs `amenityFeature` de schema.org des renseignements.
- `AccessibilityInfoJson` : la forme rangée, stricte, chaque erreur avec sa place ; 2 Mio au plus, refusée avant
  d'être lue.
- `AccessibilityInfoException`, `InvalidAccessibilityInfo`, qui nomme la place, et `UnknownEntry`.
- La cible de fuzz `accessibility-info-json`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
