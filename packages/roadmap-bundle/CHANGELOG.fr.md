<!-- phil-dev source-sha256=103f119ae63ad081cd87a195f6c4cddb53e7052e87636e977c0dfb51dfb62f7f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/roadmap-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/ideas-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.4.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, l'effacement d'`ann` ne prend plus à `Ann` ses éléments et ses liens, et le tableau `product` ne
  montre plus les éléments de `Product` : ces colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la
  casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`, et un identifiant qui ne diffère que par des
  espaces finales, que cette collation ignore, se distingue par sa longueur.
- Exige `phil/ideas-bundle` 0.4.0-alpha : les versions antérieures, où MySQL prenait l'appui d'un membre pour celui d'un
  autre, ne sont plus acceptées.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/roadmap.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Les sauts de ligne d'un texte sont écrits en `<br>` : ils se voient aussi dans une mise en page de l'application.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `PhilRoadmapBundle` et sa configuration `phil_roadmap` : le magasin et son gestionnaire d'entités, la politique ou
  les éditeurs de tous les tableaux et de chacun, les statuts des idées qui suivent la feuille de route, l'écouteur de
  la boîte à idées et le remplaçant des membres effacés.
- `Roadmap` : éléments planifiés dans les colonnes maintenant, bientôt et plus tard, avec un titre de 3 à 150
  caractères et un résumé de 5 000 au plus ; révisés, déplacés, livrés dans une version avec l'adresse HTTPS de ses
  notes, abandonnés avec une raison publique, rouverts dans la colonne quittée ou une autre, supprimés avec leurs liens.
- `Links` : idées de phil/ideas-bundle liées aux éléments ouverts du même tableau, 50 au plus par élément, chaque idée
  à un seul élément même quand deux éditeurs la lient en même temps ; une idée fusionnée refusée ; le compte d'un
  élément, somme des appuis de ses idées, relu après chaque lien ; `itemOf()` et `itemsOf()` pour 200 idées au plus.
- `IdeaEventsListener` : les comptes tenus au pas des appuis donnés et retirés, un doublon fusionné qui passe son
  élément à l'idée dans laquelle il a été fusionné, une idée supprimée qui quitte son élément.
- `IdeaStatusSync` : les idées liées en cours pour « maintenant », prévues pour « bientôt » et « plus tard », faites
  une fois livrées, quand `sync_idea_statuses` est activé ; seules les idées encore considérées changent, et l'éditeur
  doit les modérer, ce qui est vérifié avant toute écriture.
- `RoadmapPages` : les trois colonnes, les plus appuyés d'abord ; les éléments livrés et abandonnés, les plus récents
  d'abord ; un élément ; si un membre modifie.
- `RoadmapMaintenance` : les comptes d'un tableau relus, les éléments et les liens d'un membre effacé donnés au
  remplaçant, ce que fait `RoadmapPrivacy` dans les demandes d'effacement de phil/privacy-bundle.
- Les gabarits Twig `@PhilRoadmap/roadmap.html.twig`, `item.html.twig` et `changelog.html.twig`, avec leur propre mise
  en page et leurs messages en anglais et en français dans le domaine `phil_roadmap` : les trois colonnes avec le compte
  de chaque élément ; la page d'un élément avec sa colonne ou son état, sa version et le lien vers ses notes ou la
  raison de son abandon, et les idées derrière lui ; les éléments livrés ou abandonnés, les plus récents d'abord.
  L'application donne les adresses des pages et met ses formulaires dans `roadmap_actions` et `item_actions` ; le
  résumé s'affiche en texte brut tant qu'elle ne remplace pas `item_summary`.
- `NotifyIdeaAuthors` : avec phil/notifications-bundle enregistré, les auteurs des idées liées avisés, une fois chacun,
  par les types `phil_roadmap.idea_linked`, `item_moved`, `item_shipped` et `item_dropped`, déclarés à ce bundle avec
  leurs messages anglais et français ; le remplaçant des comptes effacés et les identifiants qu'une notification ne
  peut porter sont laissés de côté. `RoadmapItemSubjects` nomme l'élément par son titre, avec l'adresse de sa page
  quand `notifications.item_route` nomme la route. Options `notifications.enabled` et `notifications.item_route`.
- Le magasin Doctrine ORM, en deux tables dont les instants sont gardés en UTC quel que soit le fuseau de PHP, un lien
  ajouté par une insertion que la clé sur l'idée laisse passer une fois, et un magasin en mémoire, tenus aux mêmes tests
  de contrat.
- Des événements PSR-14 qui ne portent que des identifiants : `ItemPlanned`, `ItemRevised`, `ItemMoved`,
  `ItemShipped`, `ItemDropped`, `ItemReopened`, `ItemDeleted`, `IdeaLinked` et `IdeaUnlinked`.
- La recette Flex `recipe/0.1` : le bundle inscrit et sa configuration écrite.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
