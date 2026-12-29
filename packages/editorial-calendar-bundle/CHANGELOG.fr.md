<!-- phil-dev source-sha256=de4696b8ca29d081d99752efd6bcdef563003b2abfb76a2992f64ad5eaaec79d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/editorial-calendar-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Unreleased

La prochaine version est 0.1.0-alpha.

### Ajouté

- Le calendrier de `phil/editorial-calendar` avec Doctrine, et sa page par jour, semaine ou mois, avec des filtres par
  auteur ou autrice, rubrique et état, les jours vides, les publications en retard, et les conflits et les trous à
  vérifier. Elle fonctionne sans JavaScript, en anglais et en français, sur la mise en page de `phil/ux-kit-bundle` ; un
  contrôleur Stimulus déplace un élément en le glissant.
- `EditorialPlanner` : prévoit des éléments, y compris une idée dont le contenu n'existe pas encore, les fait passer
  d'un état à l'autre, les déplace et les met dans des lots. Un changement fait sur une ancienne révision est refusé.
- `Publications` et la commande `phil:editorial-calendar:publish` : un élément, ou un lot entier, publié avec ses
  contenus dans une seule transaction, à la main ou une fois son moment venu, et réessayé après un échec.
- Des événements une fois un changement enregistré ; l'erreur d'un écouteur va au journal, et la page ou la commande
  continue.
- Le port `ContentPublisher`, et `TransitionHandlerPublisher`, qui publie par les gestionnaires de
  `phil/scheduled-transitions-bundle` ; les transitions de ce bundle sont montrées au calendrier.
- Les droits de voir, de planifier et de publier, par des voters ou par le port `CalendarAccess` : ce qui est planifié
  ou publié n'est changé que par qui peut publier. Un élément est jugé tel qu'il était et tel qu'il serait enregistré,
  et une autre section ou un autre auteur ne donne à personne le droit de le publier.
- Des adresses iCalendar secrètes, une par compte, qui cessent de répondre quand le compte perd le droit de voir le
  calendrier.
- Les ports `ContentLibrary` et `AuthorDirectory`, pour les titres, les liens et les noms sur les pages.
- L'export et l'effacement avec `phil/privacy-bundle`.
- Les auteurs, rubriques, contenus et comptes en `utf8mb4_bin` sur MySQL et MariaDB, pour qu'`ann` n'ait jamais les
  éléments d'`Ann`.
- Des changements faits au même instant s'attendent l'un l'autre sur MySQL, MariaDB et PostgreSQL. Un verrou refusé avant
  le début du changement, comme le fait MariaDB dès 11.6.2 avec son erreur 1020, fait relire les rangées, cinq fois au
  plus ; le changement lui-même et sa publication ne s'exécutent jamais deux fois.
- La recette Flex, dans `recipe/0.1`.
