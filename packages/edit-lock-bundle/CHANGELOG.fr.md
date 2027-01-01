<!-- phil-dev source-sha256=a70e35005b9561f2f07f79650c1cf243358488ec5bf0475ee66feb1897e1bccf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/edit-lock-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Corrigé

- La feuille de style ne demande plus `--phil-color-accent`, que `phil/ux-css` ne déclare pas, avant la couleur de
  marque : une application qui lui donnait une valeur pour le bouton « Reprendre » la donne à `--pel-accent`.

## 0.4.0-alpha - 2026-12-29

### Ajouté

- Le texte d'une modification refusée parce qu'un autre rédacteur détient le bloc est montré dans la cible `lost`, à
  copier, et le bloc revient à ce qu'il était. Nouveaux libellés : `reverted`, `yourText`, `copy`, `copied` et
  `dismiss`.

### Corrigé

- Chaque bloc touché par une modification est enregistré ou retiré chez les autres, et pas seulement celui où la
  personne écrit : un paragraphe coupé en deux ne montre plus sa fin deux fois, et un bloc supprimé ou fusionné quitte
  leurs pages et le magasin de blocs. Ce que le réseau a refusé est renvoyé.
- Un éditeur fermé pendant un changement de bloc ne laisse plus le bloc suivant verrouillé jusqu'à l'expiration de son
  bail.
- Le bouton « Reprendre » prend la couleur de marque du site, donnée par PHIL UX.

### Sécurité

- [Le hub](doc/fr/mercure.md#le-hub) demande un hub Mercure 1.1.10 ou plus récent, ou FrankenPHP 1.14.3 ou plus récent
  pour son hub intégré : sur Mercure 1.1.7 à 1.1.9, un seul abonné peut ralentir toute la publication du hub
  (GHSA-rfxm-m5vr-5j49, haute), ce qu'aucune version du bundle ni de ses dépendances ne ferme.

## 0.3.3-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.3.2-alpha - 2026-12-22

### Sécurité

- [Le hub](doc/fr/mercure.md#le-hub) demande FrankenPHP 1.14.2 ou plus récent pour son hub intégré : cette version
  embarque Mercure 1.1.9 et corrige treize failles de FrankenPHP, dont une haute, qu'aucune version du bundle ni de ses
  dépendances ne ferme.

## 0.3.1-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-16

`BlockStore` gagne `descendants()`. Voir [Les blocs qui portent des blocs](doc/fr/blocks.md#les-blocs-qui-portent-des-blocs).

### Ajouté

- `EditLocks::whileHolding()` reçoit, en quatrième argument, les autres parties qu'une écriture modifie, lues dans la
  réclamation : l'écriture est refusée par `LeaseHeld` tant qu'un autre détenteur détient l'une d'elles.

### Modifié

- `BlockStore::descendants(string $resource, string $blockId): array` nomme les blocs que le magasin conserve dans un
  bloc, à toute profondeur ; chaque magasin de blocs l'implémente.
- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Le bail d'un bloc qui porte des blocs — une bascule, des colonnes — ne permet plus à son détenteur de remplacer ou de
  retirer les blocs qu'un autre détenteur détient à l'intérieur. Le bail était vérifié sur le seul identifiant du bloc,
  alors que l'enregistrement, ou le retrait, emportait chaque bloc imbriqué : un rédacteur pouvait écraser un bloc
  qu'un autre rédacteur modifiait, dans le magasin de blocs et dans l'éditeur des autres. `BlockSaves` refuse désormais
  l'enregistrement par `LeaseHeld`, dans la réclamation qui vérifie le bail, quand un autre détenteur détient un bloc
  imbriqué dans le bloc enregistré ou un bloc que le magasin conserve à l'intérieur, et le retrait quand un autre
  détenteur détient un bloc que le magasin conserve à l'intérieur. Le contrôleur de collaboration écarte
  l'enregistrement ou le retrait d'un bloc qui porte le bloc où se trouve son rédacteur.
- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.2.2-alpha - 2026-12-08

Documentation seulement.

### Sécurité

- [Mercure](doc/fr/mercure.md#le-hub) et les prérequis de l'[installation](doc/fr/installation.md) demandent un hub
  Mercure 1.1.7 ou plus récent, ou FrankenPHP 1.14.1 ou plus récent pour son hub intégré : cette version corrige treize
  failles du hub, dont cinq élevées, qu'aucune version du bundle ni de ses dépendances ne referme.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Le test d'une reprise pendant un enregistrement supprime la table de blocs qu'une exécution arrêtée a laissée avant
  de la créer.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6) et de chaque
  dépendance de développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

## 0.2.0-alpha - 2026-11-18

Les méthodes de `BlockStore` reçoivent une `Fence`, et `LeaseRepository` gagne `fence()`. Voir
[Les écritures sous un bail](doc/fr/blocks.md#les-écritures-sous-un-bail).

### Ajouté

- `Fence`, le jeton de clôture d'une écriture faite sous un bail : la clé, le détenteur et le numéro de la réclamation
  dans laquelle elle s'est exécutée, plus grand que celui de toute réclamation antérieure sur la ressource.
- `EditLocks::whileHolding()` : une écriture du détenteur sur une clé, exécutée dans la réclamation sur la ressource qui
  vérifie le bail, et à laquelle sa clôture est donnée.
- `LeaseRepository::fence()`, le numéro de la réclamation qui s'exécute sur une ressource : le compteur de
  `phil_edit_lease_resource` pour `DoctrineLeaseRepository`, un compteur par ressource pour `InMemoryLeaseRepository`.
- `BinaryKeysListener`, enregistré avec le stockage Doctrine.

### Modifié

- `BlockStore::save()` et `BlockStore::remove()` reçoivent la `Fence` de l'écriture comme dernier argument, pour un
  stockage qui garde le numéro de la dernière écriture d'un bloc et en refuse une plus ancienne par une écriture
  conditionnelle.

### Corrigé

- `BlockSaves` vérifie le bail et appelle le stockage de blocs dans une seule réclamation sur la ressource : un bail
  expiré ou repris entre la vérification et l'écriture laissait passer un enregistrement ou un retrait après la perte du
  bail. Une réclamation que le stockage a cessé d'attendre lève `LeaseHeld`, et rien n'est écrit ni signalé.
- Sur MySQL et MariaDB, la ressource, la partie et l'identifiant du détenteur des tables de baux prennent
  `utf8mb4_bin` : la collation par défaut, qui ignore la casse et les accents, louait les blocs `aB3` et `ab3` comme un
  seul. Un schéma existant a besoin de la migration qu'écrit `doctrine:migrations:diff`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `LeaseKey` et `Holder` : ce sur quoi porte un bail — une ressource, ou un seul de ses blocs par son identifiant — et
  qui le détient ; `InvalidLease` pour une clé, un détenteur ou une durée dont on ne peut pas faire un bail, et
  `EditLockException` pour chaque exception du bundle.
- `Lease` : le droit d'un détenteur d'écrire une clé jusqu'à un moment, accordé, renouvelé, transmis ou restauré,
  versionné pour qu'une écriture ne remplace que la version lue, et associé pour Doctrine à la table
  `phil_edit_lease` ; `LeasedResource`, la ligne de `phil_edit_lease_resource` que verrouille chaque réclamation sur une
  ressource.
- `EditLocks` : acquérir, battement de cœur, libérer, quitter, reprendre, détentions, présence et purge, la ressource
  entière et ses parties s'excluant mutuellement, chaque réclamation exécutée pendant qu'aucune autre réclamation sur sa
  ressource ne s'exécute, une course perdue ou une réclamation que le stockage a abandonnée retentée trois fois, la
  politique interrogée de nouveau à chaque battement de cœur, ce qui libère le bail d'un détenteur qui n'est plus
  autorisé ; `EditPolicy` et `DefaultEditPolicy` ; `LeaseHeld`,
  `LeaseLost` et `EditRefused`.
- `BlockSaves` : un bloc vérifié par `phil/ujo`, écrit seulement par le détenteur de son bail ou de celui de la
  ressource entière que la politique laisse encore le modifier, remis au `BlockStore` de l'application, et signalé aux
  autres rédacteurs avec sa place dans le document ;
  `InvalidBlock`.
- `Broadcaster` et `NullBroadcaster` ; `MercureBroadcaster` et `TurboStreams` : la présence et les blocs enregistrés
  et retirés poussés vers un sujet par ressource sous forme de Turbo Streams, privés par défaut, un hub injoignable
  journalisé.
- `LeaseRepository`, écrit par comparaison et échange, ses réclamations sur une ressource exécutées une à la fois par
  `exclusively()` ; `DoctrineLeaseRepository`, par de simples requêtes qui laissent le gestionnaire d'entités ouvert
  quand une course est perdue, chaque réclamation dans une transaction qui verrouille la ligne de la ressource, un
  interblocage ou une attente écourtée annulés et abandonnés ; `InMemoryLeaseRepository`, pour les tests.
- `PhilEditLockBundle`, configuré sous `phil_edit_lock` : `seconds`, `store`, `connection`, `holder_provider`,
  `policy`, `block_store` et `mercure` (`enabled`, activé quand MercureBundle est enregistré, `hub`, `topic_prefix`,
  `private`) ; les tables associées pour Doctrine ; le jeton CSRF du contrôleur ajouté aux jetons sans état de
  FrameworkBundle, et `CsrfProtectionPass`, qui arrête le conteneur avec un message quand
  `framework.csrf_protection` est faux ; le contrôleur et la feuille de style associés pour AssetMapper.
- `HolderProvider`, `EditLockController`, `EditLockRequest` et les routes dans `config/routes.php` : acquérir,
  battement de cœur, libérer, reprendre, quitter, présence, enregistrer et retirer, chacune pour l'en-tête propre au
  contrôleur, le `Sec-Fetch-Site` du navigateur, la vérification CSRF sans état de Symfony du jeton `phil_edit_lock`
  sur chaque `POST` (la présence, un `GET`, n'en porte aucun), un détenteur et la politique de l'application.
- `ClientConfig` : la configuration du contrôleur pour une ressource et un détenteur — les points de terminaison,
  l'URL d'abonnement du hub selon la version de protocole du hub, le sujet, la durée, la reprise offerte, le nom du
  témoin CSRF.
- Le contrôleur Stimulus `collaboration` : le bail suit le rédacteur de bloc en bloc et est gardé par des battements de
  cœur, le bloc détenu enregistré ou retiré au fil de l'écriture dans l'éditeur, les blocs des autres fermés et nommés,
  leurs enregistrements appliqués à l'éditeur de blocs, une liste des présents avec reprise, la présence demandée à
  chaque battement de cœur sans Mercure, chaque bail abandonné quand la page se ferme, des libellés en anglais et en
  français, un nouveau jeton CSRF avec chaque `POST`. Ses modules purs —
  les requêtes de bail et leur jeton à double soumission, les instantanés du
  document, la présence, les Turbo Streams, les libellés — sont testés sous l'exécuteur de tests de Node.
- La feuille de style `edit-lock.css`, sur des propriétés personnalisées qui suivent PHIL UX ou les couleurs propres à
  la page.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
