<!-- phil-dev source-sha256=e518f3bcc0baf1e9743aeb2d0f5231b68898a2178a676bea281f9f19ed05f507 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/directory-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

Les deux tables gagnent des colonnes, et les demandes ont leur
propre table : voir
[Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).

### Ajouté

- `ListingImporter` crée des fiches par lot avec les adresses, l'auteur et les dates qu'elles avaient ailleurs. Une clé
  nomme chacune, pour qu'une importation se relance sans rien créer deux fois ; une fiche refusée laisse les autres.
- Une fiche dit que ce qu'elle présente est fermé, depuis un jour quand il est connu : `Directory::close()`, `reopen()`,
  et deux champs sur la page de ses rédacteurs. L'option `list_closed` d'un genre laisse les fermées hors de sa liste.
- Un genre a ses propres champs (`fields`, avec `phil/custom-fields-bundle`), des catégories qui filtrent sa liste
  (`categories`, avec `phil/taxonomy-bundle`) et des heures d'ouverture (`opening_hours`, avec
  `phil/opening-hours-bundle`). Sans ces options, rien ne change et aucun de ces bundles n'est nécessaire.
- `contact_details` d'un genre : la page d'une fiche montre son adresse postale et les moyens de la joindre. C'est `false`
  par défaut : les fiches déjà publiées peuvent contenir des coordonnées qu'aucune page ne montrait. Le formulaire dit ce
  qu'il en est.
- Une fiche est mise en ligne et retirée à un moment choisi avec `phil/scheduled-transitions-bundle`, prouvé sur MySQL et
  PostgreSQL et documenté, avec la tâche de fond nécessaire.
- Un administrateur refuse un brouillon avec un motif, `Directory::refuse()`, que son auteur et ses rédacteurs lisent sur
  les pages de la fiche jusqu'à ce que le brouillon change.
- Une fiche dit depuis quand elle est à jour : son auteur et ses rédacteurs la confirment avec un bouton, et sa page
  montre la date.
- `reports` d'un genre : une personne connectée signale qu'une fiche n'est plus à jour, avec `phil/moderation-bundle`, dont
  les modérateurs la cachent et la rétablissent sans toucher au choix de son auteur.
- `claims` d'un genre : une personne connectée dit qu'une fiche est la sienne et ce qui le prouve ; un administrateur en
  fait une rédactrice ou la propriétaire, ou refuse avec un motif. Avant de donner la fiche à une propriétaire,
  l'administrateur dit si son auteur reste rédacteur ou n'y a plus accès.
- `claim_proof_months`, 6 par défaut : combien de mois la preuve d'une demande et le motif d'un refus restent après la
  réponse, pour que les administrateurs règlent un désaccord. La commande `phil:directory:purge-claims`, à lancer chaque
  nuit, les efface ensuite ; la réponse et sa date restent.
- `contacts` d'un genre : une fiche a plusieurs cartes de contact, une par personne ou par rôle, dans l'ordre que choisit
  son auteur, chacune réservée tant qu'elle n'est pas rendue publique. `phil/privacy-bundle` exporte une carte à sa
  personne et l'efface de toutes les versions.
- `prices` d'un genre, avec `phil/money-bundle` : des prix nommés, chacun un montant exact avec sa devise ou gratuit, et
  une note.
- `nearby` d'un genre : ses fiches par distance. Le navigateur les trie depuis la position de la personne, qui n'est jamais
  envoyée ; avec un géocodeur, le serveur les trie depuis une ville.
- Les événements `DraftRefused`, `ListingClaimed` et `ClaimDecided`, pour qu'une application prévienne les personnes.
- `Listing::createdAt()` : quand une fiche a été rédigée, gardé à partir de cette version.

### Corrigé

- Une adresse qu'une autre fiche a déjà est refusée au champ de l'adresse, dans la langue de la personne, et par
  l'historique quand un brouillon est publié trop tard. La page montrait en haut un message anglais avec un identifiant
  interne, et la publication répondait par une erreur 403.
- La page d'une fiche retirée est introuvable : elle répondait par une erreur 500.
- Une fiche que son auteur rend joignable seulement par son adresse n'est plus trouvée par la recherche de
  `phil/search-bundle`.
- `ListingVoter` dit pourquoi il refuse, dans le profileur et dans le message d'un accès refusé.
- Un nom ou une adresse de plus de 255 caractères, et l'identifiant d'un rédacteur de plus de 255 octets, sont refusés
  sur leur propre champ du formulaire, dans la langue de la personne. La page montrait en haut le message anglais du
  modèle.
- Qui écrit une version sous un identifiant de plus de 255 caractères est refusé avec un message, avant la base.
- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

### Modifié

- Les dépendances de développement nomment `phil/custom-fields`, `phil/instant-messenger`, `phil/money`,
  `phil/opening-hours`, `phil/resource`, `phil/url` et `phil/ux-kit-bundle`, dont se servent les essais des nouvelles
  options.
- **Une nouvelle fiche n'est pas listée** : seul qui a son adresse la trouve, jusqu'à ce que son auteur en décide
  autrement. Un genre qui ne liste que des commerces garde l'ancien comportement avec `listed: true`. Les fiches déjà
  écrites ne changent pas.
- `ImportedListing::$indexing` vaut `null` par défaut, pour ce qu'a une nouvelle fiche de son genre : une importation de
  pages qui étaient publiques nomme `Indexing::Listed`.
- Déclare `ext-ctype`, qui lit le numéro de page de la chaîne de requête, et `ext-mbstring`, qui compte les caractères de
  ce qu'une personne écrit.
- Exige `symfony/translation-contracts` : les formulaires traduisent les erreurs qu'ils ajoutent.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Exige `psr/clock`, `psr/event-dispatcher`, `symfony/console` et `symfony/workflow`.
- L'exportation de `phil/privacy-bundle` dit si une fiche est fermée, et depuis quand, si elle est cachée, quand
  elle a été confirmée, pourquoi une version a été refusée, et les demandes de la personne. Son effacement supprime les
  demandes.
- Le constructeur de `DirectoryRoutes` prend les cinq nouveaux mots des adresses, que `words` nomme : `refuse`, `confirm`,
  `claim`, `claims` et `nearby`.
- Le constructeur de `Directory` prend un `ContentPublisher` et une horloge : une application qui le construit à la main,
  plutôt que par le conteneur, les donne.

### Sécurité

- Exige `phil/content-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.4.2-alpha - 2026-12-29

### Sécurité

- Exige `phil/content-bundle` 0.6.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

- Une demande d'accès ou d'effacement de `phil/privacy-bundle` atteint le répertoire : seule une application qui
  appelait elle-même `Directory::eraseUser()` y effaçait un utilisateur, et rien n'exportait ce qu'il avait écrit. Quand
  ce bundle est installé, le module `directory` exporte les fiches qu'un utilisateur a rédigées ou modifie et les
  versions qu'il a signées, et en retire son identifiant. Rien à configurer ; appeler aussi `eraseUser()` ne nuit pas.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.4.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/address-bundle` 0.2.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/contact-bundle` 0.2.4-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/content-bundle` 0.5.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/geo-bundle` 0.3.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.4.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Accepte `phil/sitemap` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.1.
- Accepte `phil/geo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.2.
- Accepte `phil/geo-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1.

### Sécurité

- Exige `phil/address-bundle` 0.2.4-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/contact-bundle` 0.2.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/content-bundle` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.4-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` et
  `symfony/serializer` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ;
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627` ; `symfony/serializer` `CVE-2026-149609` (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613`
  (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé), `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/address-bundle` 0.2.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/contact-bundle` 0.2.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/content-bundle` 0.4.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/geo-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/contact` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.3-alpha - 2026-12-11

### Modifié

- Accepte `phil/geo-bundle` 0.2, la version mineure qu'ouvre sa branche principale, en plus de la 0.1.

## 0.3.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/address` 0.1.1-alpha, dont `DataImporter` n'efface plus les fichiers vers lesquels pointe un lien
  symbolique ; les versions antérieures ne sont plus acceptées.
- Exige `phil/contact` 0.1.2-alpha, qui ne copie plus une adresse électronique refusée dans ses messages, et la vérifie
  avec `phil/email-address` ; les versions antérieures ne sont plus acceptées.
- Exige `phil/geo` 0.1.2-alpha, dont les messages ne nomment plus l'adresse IP cherchée ; les versions antérieures ne
  sont plus acceptées.
- Exige `phil/address-bundle` 0.2.2-alpha, qui n'accepte plus les versions de `phil/address` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/contact-bundle` 0.2.1-alpha, qui n'accepte plus les versions de `phil/contact` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/content-bundle` 0.4.1-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/geo-bundle` 0.1.5-alpha, qui n'accepte plus les versions de `phil/geo` antérieures à son correctif de
  sécurité ; les versions antérieures ne sont plus acceptées.

### Modifié

- `DirectoryRoutes` reçoit l'identifiant d'une fiche avec `Requirement::UUID` de symfony/routing au lieu de sa propre
  expression, désormais retirée : les pages qui écrivent une fiche ne sont routées que sous un UUID de version 1 ou 3
  à 8 avec sa variante RFC 9562, en minuscules, tel que le tire `ListingId::generate()` ; toute autre valeur de la même
  forme, l'UUID nul parmi elles, est un 404 du routeur plutôt que du contrôleur.

## 0.3.1-alpha - 2026-12-02

### Corrigé

- `DoctrineUserErasure` *flushe* toutes les 500 fiches et versions qu'il parcourt (`DoctrineUserErasure::BATCH`) et
  détache celles qu'il a chargées, au lieu de garder tout le répertoire dans l'unité de travail jusqu'à un seul
  *flush* à la fin. Une fiche ou une version que l'appelant a chargée avant `erase()` reste gérée, tout comme chaque
  entité d'une autre classe.

## 0.3.0-alpha - 2026-12-01

### Modifié

- Exige `phil/address-bundle` 0.2, `phil/contact-bundle` 0.2 et `phil/ddd-bundle` 0.3, les versions mineures publiées
  le 2026-12-01, et aucune plus ancienne.
- `ListingId` utilise l'`IdentifierType` concret de `phil/ddd-bundle`, enregistré sous le nom de sa classe :
  `ListingIdType` et le nom de type `phil_directory_listing_id` disparaissent, et la colonne `id` d'une fiche ne nomme
  aucun type. Le bundle étiquette `ListingId` et exécute la passe qui l'enregistre.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.
- La liste d'un genre lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une valeur
  qui n'est pas un nombre entier (`?page=abc`, `?page=0`, `?page=-3`) montre la première page au lieu de répondre 404 ;
  une page au-delà de 999 999 999 se lit comme cette borne, et une page au-delà de la dernière répond encore 404.

### Sécurité

- Exige `phil/contact` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/content-bundle` 0.4, la version mineure publiée le 2026-12-01 : 0.3.0-alpha, qui signait les liens
  d'aperçu sous le secret lui-même et acceptait un `twig/twig` vulnérable jusqu'à 0.3.1-alpha, n'est plus acceptée.
- Exige `phil/geo` 0.1.1-alpha, qui met un délai d'expiration sur ses adaptateurs HTTP et n'envoie plus une adresse
  privée à ipstack ; les versions antérieures ne sont plus acceptées.
- Exige `phil/geo-bundle` 0.1.3-alpha, qui met les délais d'expiration de `phil_geo.http` sur ses géocodeurs et sur
  ipstack, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/sitemap` 0.1.1-alpha, qui lit une adresse comme le fait un navigateur, pour qu'un nom d'utilisateur ne
  passe plus pour l'hôte ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.2.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/content-bundle` 0.3) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.2.0-alpha - 2026-11-20

Le genre et l'auteur d'une fiche, et qui a écrit une version, se comparent octet par octet
sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM après l'écouteur de
  mappage de content-bundle, ses `FIELDS` et ses `EDITED_BY_FIELDS` : les champs qui se comparent octet par octet sur
  MySQL et MariaDB, par entité et sur chaque classe qui implémente `EditedByCapable`.

### Modifié

- Sur MySQL et MariaDB, `genre` et `author` de `phil_directory_listing`, et `edited_by` de
  `phil_directory_listing_dimension`, prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le
  schéma que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets. La migration, qu'écrit
  `doctrine:migrations:diff` :

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_directory_listing
      MODIFY genre VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
      MODIFY author VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
  ALTER TABLE phil_directory_listing_dimension
      MODIFY edited_by VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Appliquez-la avec `doctrine:migrations:migrate`, ou exécutez les instructions à la main sur MySQL et MariaDB ; la
  vérification des doublons à faire d'abord se trouve dans le guide de mise à niveau.

- `doctrine/dbal` est exigé, déjà exigé par `doctrine/orm` : `BinaryKeysListener` lit la plateforme de la connexion.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, une requête sur `author` pour l'utilisateur
  `Ann` — la liste des fiches d'un utilisateur dans une application — trouvait aussi les fiches de `ann`, et une ligne
  écrite dans le genre `Podcast` hors du bundle était listée sous `podcast`. Effacer l'utilisateur `Ann` vidait aussi
  `edited_by` sur les versions que `ann` avait écrites.

## 0.1.2-alpha - 2026-11-18

### Modifié

- `phil/content-bundle` 0.3 est accepté à côté de 0.1 et 0.2.

## 0.1.1-alpha - 2026-11-17

### Modifié

- `phil/content-bundle` 0.2 est accepté à côté de 0.1.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- L'option `allow_localhost`, `false` par défaut : `true`, en développement et en tests, permet aux pages du plan du
  site d'être sur `localhost` ou sous `.localhost` ; `DirectoryUrlProvider` la reçoit comme dernier argument.
- `Listing` (table `phil_directory_listing`) : un genre, un auteur et jusqu'à 50 éditeurs ; `ListingDimension` (table
  `phil_directory_listing_dimension`) avec les capacités de contenu flux de travail, SEO, extrait, routable et corps.
- Les capacités contact, adresse, emplacement et modifié-par, avec leurs mappages, convertisseurs de données, fusionneurs
  et normaliseurs.
- `Directory` : `create()`, `edit()`, `publish()`, `addEditor()`, `removeEditor()`, `changeIndexing()`, `draft()`,
  `published()` (avec un décalage, une limite et le lecteur de phil/indexing-consent), `find()`, `history()`, qui lit
  les versions d'une locale en une requête ; une modification par un auteur ou un éditeur attend un administrateur à
  moins que `publish_every_change` soit activé.
- Les relations entre genres, la clé `relations` : `Relation`, `Relations` et `RelatedListings` ; la capacité related
  (`RelatedCapable`, `RelatedTrait`, `RelatedPipeline`, la colonne JSON `related`) ; `Directory::related()` et
  `relationsFrom()`, les fiches liées vérifiées à `create()` et `edit()` ; un choix par relation dans `ListingType`,
  l'option `relations` ; les fiches liées sur la page d'une fiche. Les fiches liées que nomme une fiche sont lues par
  leurs identifiants, tout comme celles qui la nomment, cherchées d'abord parmi les lignes vivantes de leur genre par le
  port `RelatedLookup` et son adaptateur Doctrine `DoctrineRelatedLookup`.
- La liste d'un genre, les fiches liées et le plan du site lisent les fiches publiées en quelques requêtes, filtrées
  sur la colonne du genre, par le `PublishedRowQuery` de content-bundle. Une fiche publiée sans slug n'a pas de page,
  et en est laissée de côté.
- Qui trouve une fiche, comme son auteur le décide avec phil/indexing-consent : `Listing` implémente
  `HasIndexingConsent`, son choix gardé dans les colonnes `indexing` et `site_listed` et changé tout de suite par son
  auteur ou un administrateur, depuis la page de ses éditeurs ; la liste d'un genre et les fiches liées laissent de
  côté une fiche non listée, le plan du site toute fiche qui n'est pas listée, dans la même requête ; la page d'une
  fiche qui n'est pas listée envoie `noindex, noarchive` dans `X-Robots-Tag` et `<meta name="robots">`, et porte le
  choix sous `IndexingPolicy::REQUEST_ATTRIBUTE` pour les données structurées de la page.
- `Directory::eraseUser()`, par le port `UserErasure` et son adaptateur Doctrine `DoctrineUserErasure` : l'identifiant
  d'un compte effacé quitte les fiches qu'il a écrites ou qu'il modifie (`Listing::forget()`) et l'`editedBy` de chaque
  version qu'il a écrite ; la documentation dit quels identifiants sont gardés, pendant combien de temps, et qui les
  voit.
- `PhilDirectoryBundle`, alias d'extension `phil_directory` (`genres`, `admin_role`, `publish_every_change`,
  `sitemap_locale`, `words`, `page_size`, `relations`) ; il ajoute en tête le mappage Doctrine, le type d'identifiant
  et la racine de contenu.
- `ListingVoter` : `phil_directory.edit`, `phil_directory.editors`, `phil_directory.publish`.
- `ListingType`, `EditorsType`, `DirectoryController` et le chargeur de routes `phil_directory` : la liste, une fiche,
  son formulaire, ses éditeurs, son historique et sa publication, pour chaque genre. La liste d'un genre montre une page
  de `page_size` fiches (50 par défaut, de 1 à 500), `?page=2`, avec des liens vers la page précédente et la suivante.
- `DirectoryUrlProvider` : une section du plan du site par genre, lue par tranches de 500 ; un genre dont la clé finit
  par un trait de soulignement et des chiffres, comme `season_2`, est la section `season-2`
  (`Sitemap::sectionNamed()`).
- Les gabarits sous `@PhilDirectory`, les traductions `phil_directory` en français et en anglais.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
