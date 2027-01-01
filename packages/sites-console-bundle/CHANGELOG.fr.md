<!-- phil-dev source-sha256=f012cf99a2f6863d82b6352012c892bbc69a114ef68b2de4504f2addab74a820 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sites-console-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, une requête de l'application sur ce que le compte `ann` a fait ne trouve, n'exporte et n'efface
  plus ce qu'`Ann` a fait, et deux clés publiques qui diffèrent par la casse ne sont plus prises pour une seule : ces
  colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur
  donne `utf8mb4_bin`.

## 0.1.6-alpha - 2026-12-26

### Modifié

- Les tableaux de la console écrivent de simples rangées et cellules, sans les classes `isTable…` que `phil/ux-css` 0.9
  n'a plus.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.1.5-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/monitoring-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Le noyau de test dessine avec le kit UX de sa propre copie de travail : il lisait d'abord celui du dépôt principal, si
  bien que les tests lancés dans un worktree prouvaient une autre version du kit.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/idempotency` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `PhilSitesConsoleBundle` et sa configuration `phil_sites_console` : l'horloge, la console — la clé, le magasin, le
  gestionnaire d'entités, le client HTTP, les limites de temps, les paquets surveillés, les versions attendues, la
  conservation, les rôles, la mise en page, le sous-répertoire de la trousse, la clé suivante — et l'agent — le site,
  les clés, la clé de console suivante, le fichier de verrouillage, les paquets rapportés, les clés de réglage permises,
  l'applicateur, l'exécuteur, la santé, le pool de cache, le pool des clés, la fabrique de verrous, la dérive
  d'horloge.
- Le protocole signé : `SigningKey` et `VerifyingKey` sur Ed25519, `Protocol` avec ses en-têtes, ses actions, ses
  messages de requête et de réponse signés et ses nonces, et `Base64Url`.
- La rotation de la clé de console sans couper aucun site : `ConsoleKeys`, les clés de console courante et suivante
  qu'accepte un agent ; `ConsoleKeyRing` sur le port `ConsoleKeyStore`, avec `CacheConsoleKeyStore` et
  `InMemoryConsoleKeyStore`, où les clés configurées l'emportent une fois qu'elles changent et où un changement que le
  magasin n'a pas gardé fait échouer la rotation avec `StateNotKept`, relu après chaque écriture, pour qu'une clé
  retirée ne soit jamais déclarée retirée tant qu'on lui fait encore confiance ; l'action `keys` avec `KeyRequest`,
  qui met une clé en attente par la clé courante et en retire une par la clé qui reste, une fois par identifiant ; et,
  sur la console, `KeyRotation` avec ses magasins Doctrine et en mémoire, `ConsoleSigning`, qui passe à la clé suivante
  une fois que chaque site la détient, et `KeyRotations`, qui s'arrête au premier échec, journalise chaque étape et
  reprend, avec la cible de fuzz `key-request`.
- Les documents du protocole lus avec des bornes par `Json` et `Fields` : `StatusDocument` avec `HealthSummary` et
  `CheckState`, `Settings` et `ConfigurationRequest`, `UpdateRequest`, `Outcome`, avec la cible de fuzz
  `status-document`.
- L'agent : `RequestVerifier` — le site, la fenêtre de date, le nonce, la signature par l'une ou l'autre clé de console
  acceptée, le rejeu — et `AgentEndpoints` — l'état, les réglages poussés par `ConfigurationApplier` avec une liste de
  clés permises, les mises à jour par `UpdateRunner`, les clés de console, chacun une fois par identifiant par
  `phil/idempotency` —, servis par `AgentController` et les routes de `config/routes/agent.php`, qui lisent le corps
  jusqu'à un octet au-delà de 64 Kio et pas plus loin avant la signature, quoi que dise `Content-Length`, et répondent
  `503` quand un nonce ne peut pas être gardé.
- `LockFilePackages`, les versions de `composer.lock`, avec la cible de fuzz `composer-lock` ; `MonitoringSiteHealth`,
  la santé tirée de `phil/monitoring-bundle`, choisie par `MonitoringPass`, et `UnknownSiteHealth` ; `CacheNonceStore`,
  qui vérifie et écrit chaque nonce sous un verrou du composant Lock de Symfony, pour qu'un nonce ne passe qu'une fois,
  même sur deux serveurs en même temps, et échoue quand le pool ne l'enregistre pas.
- La console : les modèles `Site`, `Snapshot`, `ConfigurationPush`, `UpdatePlan` et `JournalEntry`, leurs magasins
  Doctrine et en mémoire, `AgentUrl` lue par `phil/url`, `Packages` pour les noms, les versions et les motifs.
- `SiteRegistry`, `Puller`, `Fleet` avec `SiteOverview` et `VersionMatrix`, `AlertRules` et l'événement
  `SiteAlertRaised`, `ConfigurationPushes`, `UpdatePlans` par lots qui s'arrêtent au premier échec, et `Journal`.
- `HttpAgentClient`, qui signe chaque requête, ne suit aucune redirection, borne le temps et la taille de la réponse et
  en vérifie la signature.
- Les écrans de `ConsoleController` et de `config/routes/console.php` — le tableau de bord, le site, les versions, le
  journal, les poussées, les plans de mise à jour —, dessinés avec les recettes `badge`, `button`, `card` et `table` de
  la trousse, en anglais et en français, avec les rôles tirés du jeton de l'utilisateur et un jeton CSRF sur chaque
  action.
- Les commandes `phil:sites-console:keys`, `keys:rotate`, `site:add`, `site:remove`, `pull`, `push`, `update:plan`,
  `update:run` et `purge`, et les messages `PullSite`, `DeliverConfigurationPush` et `RunUpdatePlan` avec leurs
  *handlers*.
- La recette Flex, qui écrit les deux moitiés en commentaire.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
