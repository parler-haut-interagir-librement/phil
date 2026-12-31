<!-- phil-dev source-sha256=fbeb7b0e832f9109a6a8392ce9a7168115117c1ffd3d040ba65cb1040a950554 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/abandoned-cart-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.1.5-alpha - 2026-12-29

### Sécurité

- Un retrait met fin à tous les paniers ouverts de l'adresse, même si un nouveau consentement est donné avant le
  balayage suivant : ces paniers recevaient un rappel.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.1.4-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-22

### Corrigé

- Le délai avant un rappel et le temps pour rouvrir un panier durent le temps prévu autour d'un changement d'heure,
  quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.1.2-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `InvalidAbandonedCart` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs
  du domaine d'un seul `catch` ; `ReminderNotSent`, l'échec d'un expéditeur, n'est pas une erreur du domaine et reste
  tel quel.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- Le paquet `phil/abandoned-cart-bundle`, sous l'espace de noms `Phil\AbandonedCartBundle\`, comme le disent sa classe
  `PhilAbandonedCartBundle` et son type `symfony-bundle` ; il a d'abord été écrit sous le nom `phil/abandoned-cart`,
  sous lequel aucune version n'a été publiée.
- `AbandonedCarts`, le service : `watch()` surveille un panier de `phil/commerce-bundle` dont l'adresse a consenti
  expressément, et reprend son délai à chaque changement ; `sweep()` rappelle une fois chaque panier resté intact
  au-delà du délai, la commande et le consentement relus d'abord, un panier laissé au-delà de la fenêtre jamais
  rappelé, 10 000 paniers au plus par appel, sous un verrou à lui pris à une `LockFactory`, un balayage lancé pendant
  qu'un autre tourne ne faisant rien et rendant `SweepResult::busy()` ; `end()` ; `purge()` efface les paniers terminés
  sans rappel et ceux rappelés au-delà de la conservation ; `purgeConsents()` efface les historiques de consentement
  retirés depuis plus longtemps que la prescription.
- `CustomerLanguage` : la langue que le client a choisie, donnée à `watch()`, gardée avec le panier et remise à
  l'expéditeur dans le `Reminder`, pour que le rappel soit écrit dans cette langue (Loi 96).
- Les deux liens d'un rappel, dont seul le SHA-256 est gardé : `reopen()` rend le panier sans connexion jusqu'à son
  échéance, `unsubscribe()` retire le consentement sur-le-champ et fonctionne pendant toute la conservation, 60 jours
  au moins.
- `ReminderConsents`, `ConsentRecord` et `ConsentSource` : consentement exprès seulement, donné par le geste du client
  et gardé avec le libellé qu'il a accepté ; aucun consentement présumé ; chaque changement gardé comme preuve, jusqu'à
  trois ans après son retrait (LCAP, art. 13).
- `ReminderPolicy` (délai de 10 heures, fenêtre de 7 jours, lien de retour de 48 heures, conservation de 90 jours,
  preuve du consentement gardée 3 ans après son retrait par défaut), `SenderIdentity` (le nom, l'adresse postale et le moyen de joindre qu'exige la LCAP), `Reminder`,
  `SweepResult`, `WatchedCart`, `WatchEnd` et `EmailAddress`.
- `OrderEndListener`, qui arrête la surveillance sur `OrderPurchased` et `OrderCancelled`.
- `Application\Port\ReminderSender`, `Domain\Contract\WatchedCarts` et `Domain\Contract\ConsentLedger` ; magasins
  en mémoire et par Doctrine DBAL, avec `AbandonedCartTables` et l'écouteur de schéma qui les ajoute à celui de l'ORM.
- `DbalWatchedCarts::save()` en un seul upsert sur PostgreSQL, SQLite, MySQL et MariaDB, pour que deux requêtes qui
  surveillent le même panier en même temps n'interrompent jamais la transaction de l'application sur PostgreSQL ; un
  enregistrement ne reprend jamais le rappel et son adresse, la fin ou une activité plus récente qu'un autre processus a
  gardés avant lui. Testé aussi sur PostgreSQL 17 et MySQL 8.4.
- `NotificationsReminderSender`, activé par `notifications` : le rappel par le canal courriel de
  `phil/notifications-bundle`, son texte dans le domaine `phil_abandoned_cart`, en anglais et en français, dans la
  langue gardée avec le panier ; un lien de désabonnement en HTTPS va aussi dans `List-Unsubscribe` et
  `List-Unsubscribe-Post` (RFC 8058).
- `AbandonedCartPrivacy`, avec `phil/privacy-bundle` (Loi 25) : le module `abandoned_cart` exporte les consentements et
  les paniers surveillés d'une personne ; son effacement supprime les paniers et retire un consentement qui tient encore
  (`ConsentSource::Erasure`), l'historique des consentements déclaré `Survives` ; `Application\Port\SubjectAddresses`
  et son `SubjectIsAddress` par défaut donnent les adresses de la personne. `WatchedCarts::ofAddress()`,
  `ConsentLedger::forget()` et `ConsentLedger::withdrawnBefore()` les servent.
- Les quatre délais par défaut écrits comme choix du paquet, avec la raison de chacun.
- `PhilAbandonedCartBundle` : la configuration `phil_abandoned_cart` (magasin, connexion, l'expéditeur, obligatoire une
  fois activé, les quatre délais, `consent_proof_years`, `lock_factory`, `privacy` et `notifications`), ses services,
  l'écouteur, et les commandes
  `phil:abandoned-cart:sweep` et `phil:abandoned-cart:purge`.
- La cible de fuzz `abandoned-cart-links` et le banc `AbandonedCartsBench`.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_abandoned_cart.yaml`, éteint jusqu'à
  ce que l'expéditeur et l'envoi soient donnés.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
