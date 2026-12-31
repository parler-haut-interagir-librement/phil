<!-- phil-dev source-sha256=00621c229d2bd1258ee7f11402adf9aecbec58e622383ee8dac08e3edf35e6e7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/map-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.2-alpha.

### Modifié

- Les dépendances de développement prennent `phil/reservation-bundle` 0.3, sa dernière version de sécurité, et aucune
  antérieure.
- Refuse `phil/reservation-bundle` avant la 0.3, sa dernière version de sécurité, quand il est installé.

## 0.4.1-alpha - 2026-12-29

### Sécurité

- Refuse `phil/reservation-bundle` avant la 0.2 quand il est installé : sur MySQL et MariaDB, les réservations d'`Ann`
  étaient trouvées pour le titulaire `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.4.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_map.kit_subdirectory`, la classe `KitComponents` et
  `phil_map_kit()` disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `phil_map_kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.

### Corrigé

- Le test navigateur sert `lib/legend.js`, que le contrôleur importe depuis la 0.3.0-alpha : sa page ne démarrait pas.

## 0.3.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- Une recherche au-dessus de chaque liste de plus d'une ligne, cachée jusqu'à ce que le contrôleur se connecte : elle
  cache les lignes, et les marqueurs, qui ne contiennent pas tous les mots tapés, sans égard aux accents ni à la casse,
  et son état dit combien sont montrées. `MapView` prend son libellé et son état comme derniers arguments, facultatifs,
  `searchLabel` et `shownLabel`.
- Les marqueurs proches à l'écran regroupés en un seul qui dit combien de lieux il tient et zoome sur eux quand on le
  choisit, refaits à chaque zoom (`Maps::CLUSTER_PIXELS`, sous `extra.phil.cluster` de la carte).
- `Maps::places()` et `Maps::neighbourhood()` prennent les `PrivacyZones` de phil/geo comme dernier argument, `zones` :
  un lieu dans une zone n'est ni un marqueur ni une ligne, une position dans une zone n'est pas comptée.
- Les messages `legend.search`, `legend.shown` et `cluster.places`, en anglais et en français.
- Un test fonctionnel de la page telle que la reçoit un navigateur sans JavaScript : les listes entières, la recherche
  cachée, aucune position de membre dans le quartier.

### Modifié

- `PrivacyGrid` calcule ses cellules avec le `CellGrid` de phil/geo, ce qui demande la prochaine version de phil/geo.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Exige `phil/geo` 0.2, la version mineure qui sort avec lui, et aucune plus ancienne.

### Corrigé

- Une cellule de la grille de vie privée qui commence à l'antiméridien a son coin ouest à -179.9999999 au lieu de -180,
  que `Coordinates` changeait en 180 : son rectangle ne couvre plus toute la Terre.

## 0.2.4-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit` 0.9, la version mineure publiée le 2026-12-11, et aucune plus
  ancienne.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-leaflet-map`, `symfony/ux-map`,
  `symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants répondent ; les versions
  antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/geo` 0.1.2-alpha, dont les messages ne nomment plus l'adresse IP cherchée ; les versions antérieures ne
  sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/geo` 0.1.1-alpha, qui borne d'un délai ses adaptateurs HTTP et n'envoie plus d'adresse privée à ipstack ;
  les versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-11-29

### Ajouté

- `tiles.proxy.http_client`, le client HTTP avec lequel le mandataire de tuiles va les chercher, et `tiles.proxy.path`,
  un modèle relatif à l'adresse de base de ce client, lu par `TilePath` : un client restreint avec
  `retry_failed.base_uris` interroge alors tour à tour les miroirs du serveur de tuiles. L'adresse qui répond est lue
  par `phil/url` avant la tuile ; `tiles.url` reste le modèle des tuiles directes.
- La cible de fuzz `map-bundle-tile-paths`.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les prérequis de développement acceptent `phil/ux-kit` 0.6, la version mineure de sa branche principale et aucune plus
  ancienne, pour que le paquet s'installe seul à côté de ce paquet.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `symfony/cache-contracts` 3.8,
  `symfony/http-client-contracts` 3.8, `symfony/translation-contracts` 3.8, …), et de chaque prérequis de développement
  (`symfony/ux-twig-component` 3.8, `symfony/stimulus-bundle` 3.8).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Des cartes sur Symfony UX Map et son pont Leaflet, décorées par leurs événements par un contrôleur Stimulus servi par
  AssetMapper, avec une feuille de style sur les jetons de PHIL UX.
- `TileSource` : le modèle de tuiles lu par `phil/url`, son attribution et sa grille.
- Le mandataire de tuiles, par défaut : des tuiles récupérées par le site sous son propre agent utilisateur, gardées
  dans un pool de cache, bornées en taille et en temps, sans jamais transmettre quoi que ce soit du visiteur ; les
  échecs répondus par une 502 et non gardés.
- Des tuiles directes sans référent et, par défaut, sans témoins ; ou aucune tuile.
- `PmtilesLayer` : une archive PMTiles hébergée par le site, matricielle ou vectorielle, lue par `pmtiles` ou
  `protomaps-leaflet` de l'import map, qui se rabat sur les tuiles du mandataire quand le paquet manque.
- `MapPlace` et `SiteAddress` : des lieux de `phil/geo` comme marqueurs, leurs textes échappés.
- `PrivacyGrid` et `Neighbourhood` : des positions comptées par cellule d'une grille fixe, seules les cellules qui
  atteignent le minimum montrées, jamais une position.
- `FloorPlan` et `Booth` : des plans sur le système de référence plat de Leaflet, comme image ou comme tuiles, leurs
  kiosques dans les classes de leurs états.
- `BoothAvailability`, avec `ReservationBoothAvailability` sur `phil/reservation-bundle`, mis en place quand c'est un
  service, et `UnknownBoothAvailability`.
- `ImageTiler`, `GdImageTiler` et `phil:map:tile-image` : de grandes images coupées en tuiles avec GD, leur taille
  vérifiée avant leurs pixels.
- `Maps`, `MapView` et `phil_map()` : chaque carte avec la liste de ce qu'elle montre, dessinée avec la recette Item du
  kit PHIL UX, visible sans JavaScript ; les mots en anglais et en français.
- La recette Flex dans `recipe/0.1` : le bundle, les tuiles du mandataire et la route du mandataire.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
