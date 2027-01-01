<!-- phil-dev source-sha256=e82f84917d3e47f1c4899525131446ed15141422ca97b7342ff2ff0340d7ff83 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/library-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- Un exemplaire qui a changé de mains pendant que le formulaire du comptoir était ouvert n'est plus repris à son nouveau
  membre : la page dit « Le prêt a changé. Vérifiez l’exemplaire. » et garde ce qui a été saisi. `Loans::giveBack()`
  prend le moment où le retour a commencé, `$seenAt`, et refuse un prêt plus récent avec la raison `changed`.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit plus les prêts d'`Ann`, leurs limites ne comptent plus les prêts l'une de l'autre,
  et oublier l'une n'oublie plus l'autre : le membre d'un prêt ne fixait aucune collation, si bien qu'il ignorait la
  casse. `BinaryKeysListener` lui donne `utf8mb4_bin`.

### Modifié

- Le comptoir et `Catalogue::copyByBarcode()` trouvent l'exemplaire qui porte exactement le code à barres, puis celui qui
  le porte en majuscules, pareil sur toutes les bases de données : MySQL et MariaDB ignoraient la casse et les accents,
  PostgreSQL et SQLite non. `BinaryKeysListener` donne `utf8mb4_bin` au code à barres et à l'article de stock d'un
  exemplaire, et deux codes à barres peuvent maintenant ne différer que par la casse.
- Un prêt déplace l'article de stock que l'exemplaire nomme exactement, sinon en majuscules, et lève `UnknownStock`
  autrement.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.2.0-alpha - 2026-12-22

### Modifié

- **Rupture.** La page d'un titre lit les prêts de tous ses exemplaires en une requête : elle en faisait une par
  exemplaire. `Loans::holding()` et le port `LoanRepository` prennent plusieurs exemplaires.
- Un test tient le catalogue et la page d'un titre à leur nombre de requêtes, afin qu'aucune requête ne s'ajoute pour
  chaque ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Corrigé

- Le rappel d'un prêt part le nombre de minutes d'avance prévu autour d'un changement d'heure, quand l'horloge est dans
  un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.1.6-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`,
  `symfony/serializer` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726`
  (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627` ; `symfony/serializer` `CVE-2026-149609` (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613`
  (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé), `CVE-2026-149615` et `CVE-2026-149636` ;
  `symfony/validator` `CVE-2026-151738` (élevé).

## 0.1.5-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).

## 0.1.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.1.3-alpha - 2026-12-08

### Modifié

- Les pages d'un titre reçoivent son identifiant avec `Requirement::UUID` de symfony/routing au lieu de leur propre
  expression : un titre n'est maintenant acheminé que sous un UUID de version 1 ou 3 à 8 avec sa variante RFC 9562, en
  minuscules, comme le tire `Uuid::v7()` ; toute autre valeur de même forme, l'UUID nul parmi elles, est un 404 du
  routeur.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne de
  requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- Le catalogue lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` au lieu de son propre
  motif : une valeur qui n'est pas un nombre entier montre toujours la première page, et une page au-delà de 1 000
  montre maintenant la millième au lieu de la première.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `easycorp/easyadmin-bundle` 5.10, `doctrine/persistence` 4.2).
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous la 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Title`, `Copy` et `Loan`, associés à `phil_library_title`, `phil_library_copy` et `phil_library_loan`, les moments
  dans des colonnes `datetime_utc_immutable`, chacun avec une version ; le code-barres d'un exemplaire unique, son état
  (`CopyCondition`), sa note et l'article `phil/stockroom` qu'il est ; le membre d'un prêt un identifiant stable, une
  adresse courriel refusée (`Member`), ses états (`LoanStatus`), ses renouvellements, son dernier rappel et ses avis ;
  `InvalidLibraryData`.
- `Record`, la description d'un titre (`TitleKind`) : nom, ISBN vérifié par son chiffre de contrôle et gardé en
  ISBN-13, créateurs, éditeur, année, joueurs, durée d'une partie, âge minimal, langue et résumé, chacun borné.
- Les ports `TitleRepository`, `CopyRepository` et `LoanRepository` et leurs adaptateurs Doctrine : l'ORM pour une
  entité et les listes courtes, DBAL pour les comptes et les changements en lot de l'historique.
- `Catalogue` : des titres ajoutés et décrits, des exemplaires ajoutés avec des codes-barres uniques, évalués et liés à
  un article de la réserve.
- `Loans` sur `phil/reservation`, chaque exemplaire une ressource d'une unité : `lend()`, dû à la fin de son dernier
  jour selon l'horloge de la bibliothèque, `reserve()`, `checkOut()`, `renew()` à partir de la date d'échéance,
  `giveBack()` avec l'état de l'exemplaire, `cancel()`, `lose()`, `isFree()`, `holding()`, `ofMember()` et
  `forgetHistory()` ; la limite de prêts ouverts du membre et le blocage d'un exemplaire en retard ; chaque prêt
  réclamant son exemplaire, pour que deux prêts d'un même exemplaire faits en même temps ne soient pas gardés tous les
  deux ; `LoanRefused` avec un motif stable et ses paramètres, `NotFound` ; les événements `CopyLent` et
  `CopyReturned`, avec des identifiants seulement ; `LoanPolicy`.
- Le port `StockLink`, `StockroomLink`, qui fait sortir l'article `phil/stockroom` d'un exemplaire lié vers le prêt, le
  ramène ou le déclare perdu, le prêt comme détenteur, et `NoStockLink` ; avec `phil/stockroom-bundle`, sa réserve prise
  par défaut et chaque mouvement exécuté dans ses transactions, son article verrouillé.
- Le port `LoanTransaction` et `DbalLoanTransaction` : un prêt qui déplace du stock — prêté, sorti, rendu, perdu —
  gardé avec son mouvement dans une seule transaction quand les tables de la réserve sont sur la connexion de la
  bibliothèque.
- `TitleSearch` et `DbalTitleSearch` : des mots dans le nom ou les créateurs, `%` et `_` pris littéralement, un ISBN
  sous l'une ou l'autre forme, une sorte, un groupe de joueurs, une durée, un âge, une langue et les titres présents
  sur les tablettes, par page, avec les exemplaires et ceux sur les tablettes comptés (`SearchCriteria`,
  `SearchResult`, `TitleRow`).
- `Reminders` avec le port `ReminderSender` : des rappels avant la date d'échéance, des avis de prêt en retard tous les
  tant de jours jusqu'à un nombre, chacun envoyé une seule fois, aucune amende comptée ; `MessengerReminderSender` et le
  message `SendLoanReminder`, des identifiants seulement.
- `phil:library:send-reminders` et `phil:library:forget-history`.
- `LoanHistoryPrivacy`, le module `library` de `phil/privacy-bundle` : les prêts d'un membre exportés, et oubliés à
  l'effacement.
- Les pages, dessinées par les recettes `Alert`, `Badge`, `Button`, `Card` et `Table` de la trousse PHIL UX : le
  catalogue cherché par un formulaire envoyé en GET et paginé par des liens, sans JavaScript ; un titre et
  l'emplacement de chaque exemplaire ; les prêts du membre par le `MemberResolver` de l'application ; le comptoir ;
  l'administration des titres et des exemplaires ; les prêts en retard ; les pages du personnel derrière un rôle,
  refusées sans sécurité ; `SearchType`, `LendType`, `ReturnType`, `TitleType` et `CopyType` ; les textes dans le
  domaine `phil_library` et les messages des contraintes dans `validators`, en anglais et en français ;
  `phil_library_kit()` et `phil_library_timezone()`.
- `LibraryAdmin`, les liens d'une administration EasyAdmin vers les pages.
- La configuration `phil_library` : fuseau horaire, prêts, rappels, historique, lot, taille de page, résolveur de
  membres, réserve, rôles, mise en page et sous-répertoire de la trousse.
- La recette Flex dans `recipe/`, prête pour le dépôt des recettes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
