<!-- phil-dev source-sha256=c76c2aaac89046724404ed36e82aa7daf81095b2c9a73d2bc45d6b0dca64370e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/saml-sp-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Sécurité

- Exige `phil/saml-sp` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-22

### Ajouté

- `shared_pool`, désactivé par défaut : déclare que chaque serveur partage le magasin de `cache_pool`, quand sa
  définition ne le dit pas.
- `PoolLocality::isShared()` : si une réserve est sur l'adaptateur Redis, Valkey, Memcached, PDO, Doctrine DBAL, MongoDB
  ou Couchbase de Symfony.

### Modifié

- Exige `phil/saml-sp` 0.2, dont le `LogoutProcessor` reçoit la garde de rejeu ; les versions plus anciennes ne sont
  plus acceptées.

### Sécurité

- Dans l'environnement `prod`, sans base de données, le conteneur ne se construit pas quand rien ne dit que chaque
  serveur partage `cache_pool` — une classe de l'application, `TagAwareAdapter`, une chaîne de réserves —, sauf avec
  `shared_pool` ou `single_server` : une telle réserve était tenue pour partagée, y compris `cache.app.taggable` sur le
  système de fichiers.
- Une requête de déconnexion envoyée de nouveau est refusée avec 400, ni annoncée ni répondue : son ID est retenu avec
  les assertions acceptées, dans la même table ou la même réserve de cache.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/cache` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/cache` `CVE-2026-149635` (élevé) et `CVE-2026-149637` (élevé).

## 0.1.4-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` et
  `symfony/security-http` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/saml-sp` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/saml-sp` 0.1.2-alpha, dont les messages montrent une adresse de métadonnées par sa seule origine ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.
- Le témoin qui lie une connexion à son navigateur expire à l'heure de l'horloge du bundle (`clock`), et non plus de
  celle du système : `SamlController` prend l'horloge en dernier, facultative, le `Clock::get()` de Symfony en son
  absence. `symfony/clock` est requis.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/saml-sp` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- La configuration `phil_saml_sp` : le fournisseur de services — l'identifiant d'entité, les paires de clés de
  signature et de chiffrement en PEM, le format de l'identifiant de nom, les requêtes signées —, les options de sécurité
  — la dérive d'horloge, l'âge d'une réponse, SHA-1, la plus petite clé RSA, localhost, la liaison au navigateur, le
  témoin —, les cibles, le pool de cache, le magasin des assertions acceptées, l'horloge, le client HTTP, et les
  fournisseurs d'identité par clé, chacun avec ses métadonnées tirées d'une adresse, d'un fichier ou de XML, les
  certificats avec lesquels il doit être signé, un préréglage de noms de revendications (Microsoft Entra ID, Okta,
  LDAP), ses noms d'attributs, ses rôles de groupe, ses rôles par défaut, et ce que doivent être ses réponses.
- `IdentityProviders` : les fournisseurs d'identité, leurs métadonnées par le cache de phil/saml-sp, le fournisseur de
  services que voit chacun, ses routes comme identifiant d'entité par défaut ; oubliés entre les requêtes d'un
  *worker*.
- Les routes de chaque fournisseur d'identité : les métadonnées du fournisseur de services, la connexion avec une cible
  locale, le service consommateur d'assertions et le service de déconnexion.
- `SamlLogin` et `SamlAuthenticator` : une connexion mémorisée sous son identifiant, qui voyage comme état de relais,
  liée par un témoin `Secure`, `HttpOnly`, `SameSite=None` au navigateur qui l'a commencée, complétée par les
  vérifications de phil/saml-sp, la personne renvoyée vers un chemin local seulement ; un refus répond 403 sans détail.
- `SamlAccounts`, `SamlUsers`, `SamlUser` et `SamlUserProvider` : le compte de l'application trouvé ou créé à la
  première connexion, ou un utilisateur de la session avec les rôles que donnent ses groupes ; aucun SCIM.
- `SamlLogout`, `SingleLogoutListener` et le service de déconnexion : la déconnexion de Symfony transmise au
  fournisseur d'identité, sa réponse vérifiée selon la requête, et la déconnexion du fournisseur d'identité mettant fin
  à la session du navigateur et recevant une réponse, chaque message signé.
- Les événements `SamlLoginSucceeded`, `SamlAccountCreated`, `SamlLogoutReceived` et `SamlResponseRefused`.
- Les assertions acceptées dans la table de `DbalReplayGuard` sur la connexion Doctrine DBAL quand l'application en a
  une, `CacheReplayGuard` sur le pool de cache autrement, par `replay_guard` (magasin, connexion, table) ;
  `phil:saml:purge-assertions`, qui supprime les lignes échues, pour une tâche planifiée.
- Dans l'environnement `prod`, un pool de cache local à chaque serveur — APCu, array, filesystem, system, `cache.app`
  par défaut — refusé comme magasin des assertions acceptées à la construction du conteneur, avec ce qu'il faut faire,
  sauf si `single_server` dit que l'application tourne sur un seul serveur.
- `phil:saml:check` : les métadonnées de chaque fournisseur d'identité relues, et l'échéance de chaque certificat.
- La page de la liaison HTTP-POST, sans script en ligne, et son contrôleur Stimulus ; la recette Flex et son test.
- Des tests unitaires et une application de test qui se connecte, refuse un rejeu et un autre navigateur, et se
  déconnecte dans les deux sens.
- La documentation dans `doc/`, avec des guides pour Microsoft Entra ID et Okta, indexée par le README ;
  `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
