<!-- phil-dev source-sha256=7531a2cdf333d212a1b3d205539c087a683a44a59ac85bb6c4779426fcb027db -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/tenancy-database-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Modifié

- N'exige plus que `phil/ddd`, et non `phil/ddd-bundle`, dont il ne se servait pas. Une application qui emploie
  elle-même `phil/ddd-bundle` l'exige dans son propre `composer.json`.
- Accepte `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche principale, ainsi que la 0.4.1.

## 0.3.1-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Exige `phil/tenancy-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-26

### Modifié

- Une requête dont l'hôte sert un locataire est vérifiée une fois au lieu de deux, tant qu'elle reste dans ce
  locataire : trois requêtes SQL au lieu de six avec les placements et les suspensions dans la base. Une requête qui
  continue dans un autre locataire, celui de son compte, est toujours vérifiée pour celui-là.
- **Rupture.** Un déplacement est refusé avec `TenantNotCopyable`, avant que le locataire ne soit suspendu, quand des
  tables qui ne sont pas limitées au locataire référencent les lignes qu'il supprimerait
  ([limites](doc/fr/moving-tenants.md#limites)).
- **Rupture.** Un déplacement attend `move.drain` secondes, 30 par défaut, une fois le locataire suspendu, et demande
  MySQL, MariaDB ou PostgreSQL. `TenantMover` reçoit `MoveLocks`, un nouveau service, et l'attente. Exige `symfony/lock`.
- `phil:tenancy:database:move` reprend un locataire qu'un déplacement interrompu a laissé suspendu dans la cible, et
  s'arrête sur SIGINT et SIGTERM : annulé, ou terminé une fois le locataire placé.

### Ajouté

- `phil:tenancy:database:move --purge=<base>` supprime les lignes qu'un locataire a laissées dans une ancienne base.

### Corrigé

- Un locataire refusé avec `TenantSwitchInTransaction` laisse actif le locataire d'avant, avec sa connexion et sa
  transaction : la connexion était fermée, et le travail non validé perdu.
- Une écriture arrivée pendant que la source d'un déplacement était vidée était supprimée avec elle. Les lignes sont
  verrouillées dès leur comparaison, et celles qui se trouvent ensuite dans la source sont énumérées.
- Deux déplacements simultanés d'un même locataire sont refusés : chacun pouvait supprimer les lignes de l'autre.
- Vider la source d'un déplacement supprimait en cascade les lignes qui référencent celles du locataire depuis une table
  hors du plan.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige `phil/tenancy-bundle` 0.4.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Exige `phil/tenancy-bundle` 0.3.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.

### Sécurité

- Exige `phil/tenancy-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.10-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/tenancy-bundle` 0.2.6-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.9-alpha - 2026-12-11

### Ajouté

- `RefuseTenantConnectionTransport` décore la fabrique de transports Doctrine de Messenger et refuse, avec
  `QueueFollowsTenant`, un transport sur la connexion qui suit le locataire, dès qu'il est construit : au démarrage d'un
  *worker* ou de `messenger:setup-transports`, ou au premier message qui lui est envoyé. Un message envoyé dans un
  locataire dédié était écrit dans la base de ce locataire, où le *worker* ne le lisait jamais. Le message dit de mettre
  la file sur une connexion à elle sur la base partagée, comme `doctrine://messenger`, ou sur Redis ;
  `doc/connection.md` montre comment.

## 0.1.8-alpha - 2026-12-08

### Sécurité

- `StoreTables::upsert()`, désormais marquée `@internal`, écrit les noms de sa table et de ses colonnes dans
  l'instruction et lie les valeurs : elle refuse, avec une `InvalidArgumentException`, un nom qui n'est pas une lettre
  minuscule ou `_` suivi de lettres minuscules, de chiffres ou de `_`, et une colonne à remplacer que la ligne ne donne
  pas. Les magasins du bundle l'appellent avec leurs propres noms constants, qui passent ; une clé d'une ligne venue
  d'ailleurs ne peut plus atteindre le SQL.
- Exige `phil/tenancy-bundle` 0.2.5-alpha, dont la documentation demande FrankenPHP 1.14.1 ou plus récent en mode worker
  ; les versions antérieures ne sont plus acceptées.

## 0.1.7-alpha - 2026-12-02

### Corrigé

- `MigrationRunner` n'enregistre plus une fonction d'arrêt à chaque exécution. Un *worker* qui exécutait les
  migrations encore et encore en gardait une par exécution, avec l'exécuteur qu'elle retenait, jusqu'à son arrêt ; le
  processus en garde maintenant une, enregistrée par la première exécution, et chaque exécution reprend l'arrêt de ses
  migrations quand elle se termine. Une erreur fatale arrête encore les migrations en cours.

## 0.1.6-alpha - 2026-12-01

### Sécurité

- Exige `phil/tenancy-bundle` 0.2.4-alpha, dont le `TenantMiddleware` quitte le locataire après chaque message qu'un
  *worker* a consommé, pour que le message suivant ne commence plus dans celui-ci ; les versions antérieures ne sont
  plus acceptées.
- `RollBackOpenTransactionsMiddleware`, sur chaque bus après le `TenantMiddleware` de `phil/tenancy-bundle` et avant le
  middleware Doctrine, annule les transactions qu'un message consommé par un *worker* a laissées ouvertes, dans le
  processus qui l'a traité, avant que le locataire soit quitté. Dans un enfant de `messenger:consume --concurrency`, le
  message suivant, d'un autre locataire, ne s'exécute plus à l'intérieur de la transaction, ni derrière les verrous, du
  précédent : les événements du *worker* qui terminaient un message sont distribués dans le parent, qui ne détient
  aucune connexion de l'enfant.

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- `RollBackOpenTransactions` n'écoute plus `WorkerMessageHandledEvent` et `WorkerMessageFailedEvent` ; son
  `rollBack()` annule sans quitter le locataire, pour le middleware.
- La documentation de la connexion explique `messenger:consume --concurrency` : où un message se termine, et les
  connexions de chaque enfant, à additionner par serveur de base de données.

## 0.1.5-alpha - 2026-11-29

### Sécurité

- `RefuseUnavailableTenantMiddleware` s'exécute aussi avant le middleware Doctrine d'une connexion DBAL seule
  (`doctrine_dbal_ping_connection`, `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger`,
  `doctrine_dbal_transaction`), par `TenantMiddleware::BEFORE` de `phil/tenancy-bundle` : le message d'un locataire
  suspendu est refusé avant qu'une connexion à sa base soit sondée ou qu'une transaction y soit ouverte.

## 0.1.4-alpha - 2026-11-27

### Modifié

- `RefuseUnavailableTenantMiddleware` porte le `#[AsMessageMiddleware(bus: '*')]` de Messenger, après le
  `TenantMiddleware` de `phil/tenancy-bundle` et avant le middleware Doctrine, et le bundle l'enregistre en
  autoconfiguration : il va sur chaque bus sans être listé. Un bus dont la configuration le liste le garde là où la
  configuration le place.

## 0.1.3-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/persistence` 4.2, `phil/tenancy-bundle` 0.2, …) et de chaque dépendance de développement
  (`doctrine/doctrine-bundle` 3.4, `doctrine/collections` 3.1).

## 0.1.2-alpha - 2026-11-20

### Modifié

- Il accepte `phil/tenancy-bundle` 0.2 à côté de 0.1.
- Les tests vérifient qu'un processus arrêté a pris fin avec `kill -0`, sans `ps`, que certains conteneurs
  n'installent pas.
- Les tests d'intégration sur un serveur tiennent un verrou de ce serveur, un verrou consultatif de PostgreSQL ou un
  verrou nommé de MySQL, de la création de leurs bases jusqu'à leur suppression : deux processus ou deux copies de
  travail qui les exécutent en même temps ne suppriment jamais les bases l'un de l'autre.

## 0.1.1-alpha - 2026-11-17

Les transactions laissées ouvertes à la fin d'une unité de travail sont annulées, et le
locataire est alors quitté, dans un *worker* comme dans tout autre processus.

### Ajouté

- `RollBackOpenTransactions`, qui écoute `kernel.terminate`, `console.terminate`, `WorkerMessageHandledEvent` et
  `WorkerMessageFailedEvent` : une transaction encore ouverte sur la connexion qui suit le locataire, ou sur
  `phil_tenancy_database.store_connection`, est annulée à chaque niveau, avec un avertissement qui ne nomme que le
  locataire ; une connexion qui ne peut annuler est fermée ; une connexion jamais ouverte n'est pas créée. Le locataire
  est ensuite quitté, et la connexion revient à la base partagée. `PhilTenancyDatabaseBundle::ROLLBACK_PRIORITY`.
- Le test d'intégration de deux locataires qui se relaient dans un même *worker*, sur MySQL et PostgreSQL : un noyau
  qui sert des requêtes pour le locataire partagé, le locataire dédié puis de nouveau le partagé, puis des requêtes qui
  lèvent une exception au milieu d'une transaction, chacune vérifiée pour sa base, sa table d'identité, ses
  transactions et son cache.
- La documentation de ce qui arrive à la fin d'une unité de travail et à la réinitialisation d'un *worker*.

### Modifié

- À `kernel.terminate`, après les écouteurs de l'application, le locataire de la requête est quitté, plutôt qu'à la
  réinitialisation de la requête suivante : un écouteur de `kernel.terminate` d'une priorité inférieure à `-2048`
  s'exécute hors du locataire.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `TenantDatabaseRouter`, `TenantDatabaseMiddleware` et `TenantDatabaseDriver` : les paramètres de la connexion gérée
  réécrits à son ouverture, jamais à la compilation du conteneur — le nom de base d'un locataire dédié, et le compte,
  l'hôte et le port de `TenantCredentials` quand il les donne ; une connexion attachée à une seule base pour un
  déplacement.
- `TenantConnectionSwitch`, une activation de locataire : le placement lu à chaque entrée, la connexion fermée et
  routée vers la base du locataire, refusée à l'intérieur d'une transaction ouverte (`TenantSwitchInTransaction`), les
  gestionnaires d'entités de la connexion vidés à chaque changement de locataire, et de nouveau la base partagée à la
  sortie et à `kernel.reset`, une transaction laissée ouverte abandonnée avec un avertissement.
- `ConfiguredPlacements`, le `TenantPlacement` de `phil_tenancy_database.dedicated` ; les ports `PlacedTenants` et
  `PlacementStore`.
- `DbalPlacementStore`, avec `placement: dbal` : les placements dans la table `phil_tenancy_placement` de la base
  partagée, une ligne par locataire trouvée par le SHA-256 de sa référence, écrite par un *upsert* et relue par
  `Placement::dedicated()` ; un déplacement ne demande aucun code de l'application.
- `TenantDatabaseAvailability`, avec `DbalTenantDatabaseAvailability`, la valeur par défaut : les bases et locataires
  suspendus dans la table `phil_tenancy_suspension` de la base partagée, gardés jusqu'à leur reprise, à travers un cache
  vidé, un déploiement et un redémarrage ; `CacheTenantDatabaseAvailability`, avec `availability: cache`, sur le bassin
  `phil_tenancy_database.availability`, construit sur `cache.app` et partagé par chaque locataire, documenté comme non
  durable ; `TenantAvailabilityGuard` et `TenantDatabaseUnavailable`.
- `StoreTables`, les deux tables et leur *upsert* pour MySQL, MariaDB, PostgreSQL et SQLite, et
  `StoreSchemaListener`, qui les ajoute au schéma que compare `doctrine:migrations:diff`, pour la connexion qui suit le
  locataire ou pour `store_connection` ; aucune classe de migration n'est fournie, le diff de l'application écrit la
  migration des tables dans son propre espace de noms.
- `PinnedConnection` : une connexion à elle, avec les paramètres et la configuration de la connexion gérée, attachée à
  une seule base — la source et la cible d'un déplacement, et `phil_tenancy_database.store_connection`, la base
  partagée des magasins `dbal`, fermée à la réinitialisation du noyau.
- `RefuseUnavailableTenant`, le `503` avec un `Retry-After` pour un locataire suspendu, avant le pare-feu et après que
  le locataire du compte est résolu ; `RefuseUnavailableTenantMiddleware`, qui laisse les messages d'un locataire
  suspendu à la stratégie de nouvelle tentative.
- `MigrationRunner`, `MigrationTarget`, `MigrationResult` et `MigrationTargets` : la commande de migration exécutée une
  fois par base dans un processus à elle, au plus `concurrency` à la fois, avec un délai d'expiration ; une base qui
  échoue est suspendue et une base qui réussit reprend ; les 4 derniers Kio de chaque sortie gardés pour la console,
  jamais journalisés.
- `MigrationStop` et l'arrêt d'une exécution : les migrations en cours reçoivent SIGTERM, ont
  `migrations.grace_period` secondes, puis sont tuées, et attendues, chacune des migrations interrompues suspendue,
  celles qui n'ont pas commencé laissées telles quelles et signalées comme telles ; une seconde demande tue tout de
  suite. Une exception, ou une erreur fatale à l'arrêt, arrête aussi les migrations en cours : aucune ne survit à la
  console.
- La commande `phil:tenancy:database:migrate`, avec `--only` et `--concurrency` ; arrêtée par SIGINT ou SIGTERM, elle
  attend que ses migrations s'arrêtent, liste les bases qu'elle n'a pas migrées et se termine avec 128 plus le numéro
  du signal.
- `TenantDatabaseCreator` et la commande `phil:tenancy:database:create` : la base d'un locataire dédié créée sur le
  serveur de la connexion partagée, si elle manque, puis migrée.
- `CopyPlan` et `CopyTable` : les tables d'un locataire lues dans le mappage — les racines propres au locataire
  ordonnées selon leurs références, les tables d'une hiérarchie jointe, les tables de jointure des associations
  plusieurs-à-plusieurs ; `TenantNotCopyable` pour les tables qui se référencent l'une l'autre et les clés de plusieurs
  colonnes.
- `TenantMover`, `MoveReport` et la commande `phil:tenancy:database:move` : le locataire suspendu, ses lignes copiées
  en une transaction, comparées table par table, son placement consigné, la source vidée à moins de `--keep-source` ;
  tout échec avant cela annule le déplacement (`TenantNotMoved`). Les séquences de PostgreSQL rattrapent les clés
  copiées.
- `DatabaseCredentials`, jamais affichés par *dump* ni sérialisés, et `CredentialSeal`, le format scellé
  `ptdb.v1.xchacha20poly1305.`, lié à sa base.
- La configuration `phil_tenancy_database` : `connection`, `entity_manager`, `placement` (`dbal` ou un identifiant de
  service), `dedicated`, `credentials`, `availability` (`dbal`, `cache` ou un identifiant de service),
  `store_connection`, `retry_after`, `migrations`, avec son `grace_period` ; `dedicated` à côté de `placement: dbal`,
  et un `store_connection` qui suit le locataire, refusés.
- Des tests d'intégration sur de vrais serveurs MySQL et PostgreSQL, sautés sans eux : deux locataires de chaque sorte
  dans une même requête, le refus de transaction, la réinitialisation, la création, une migration en échec qui reçoit
  un `503`, et des déplacements qui réussissent, entrent en collision ou perdent leur magasin ; avec les magasins
  `dbal`, les placements lus dans la base partagée pendant qu'on est entré dans un locataire dédié, un déplacement
  consigné dans la table, et des suspensions qui survivent à un cache vidé. Les tests MySQL lisent
  `PHIL_TENANCY_DATABASE_TEST_MYSQL_URL` avec un compte qui peut créer des bases. Sans serveur, la commande de
  migration dans une console à elle, qui reçoit SIGTERM, SIGINT ou se termine par une erreur fatale pendant que des
  migrations lentes s'exécutent, n'en laisse aucune en cours.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
