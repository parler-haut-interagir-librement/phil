<!-- phil-dev source-sha256=d089ca02d4eabfacb567c9efce97fdc4f74a81634e0d56136d901d5c00e75e4c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/saml-sp-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `public_origin` : l'adresse du site, comme `https://example.com`, sur laquelle sont les adresses du fournisseur de
  service. Une recette pour la 0.3 la lit dans `APP_PUBLIC_ORIGIN`.
- `SamlAttributes::SESSION_END`, l'attribut du jeton qui contient la fin de la session chez le fournisseur d'identité,
  et `SamlSessionExpired`, la raison d'une session terminée à ce moment.

### Modifié

- **Rupture** : dans l'environnement `prod`, une application qui a un fournisseur d'identité et ni `public_origin` ni
  `framework.trusted_hosts` ne démarre plus, qu'elle ait un `entity_id` fixe ou non. Réglez l'un des deux avant la mise
  à jour.
- **Rupture** : `SamlLoginSucceeded` est annoncé une fois la connexion acceptée par Symfony, et non plus par
  `SamlUsers::user()`. Un écouteur qui refusait une connexion par une exception passe à un `UserChecker`.
- Une session se termine en même temps que celle du fournisseur d'identité, au `SessionNotOnOrAfter` de l'assertion plus
  `clock_skew`, quand le fournisseur d'identité en envoie un.
- `SamlLogoutReceived` est annoncé après la fin de la session du navigateur, et non plus avant.
- Sans clé de signature, les métadonnées ne publient plus le service de déconnexion, qui ne pouvait pas répondre :
  demandez à chaque fournisseur d'identité de les importer de nouveau.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- L'audience et le destinataire attendus d'une assertion ne suivent plus un en-tête `Host` non contrôlé. Avec un
  fournisseur d'identité qui signe pour plusieurs services avec une seule clé, l'exploitant d'un autre de ces services
  pouvait se connecter à la place de quelqu'un, avec l'assertion faite pour son propre service.
- Une requête de déconnexion du fournisseur d'identité met fin à la session du navigateur dès qu'elle est vérifiée. Sans
  clé de signature, sans service de déconnexion dans les métadonnées du fournisseur d'identité, ou quand un écouteur de
  `SamlLogoutReceived` échouait, la session restait ouverte, et la requête renvoyée était refusée comme un rejeu.
- Une réponse à une requête de déconnexion en attente est refusée à la connexion et, avec `bind_to_browser`, une requête
  liée à aucun navigateur aussi : un membre de l'organisation pouvait connecter une autre personne à son propre compte.
- `SamlLoginSucceeded` n'est plus annoncé pour une personne que le `UserChecker` refuse, comme un compte suspendu.
- Exige `phil/saml-sp` 0.3, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées. La raison
  de `SamlResponseRefused` ne répète plus un statut écrit par un inconnu, et `phil:saml:check` garde les métadonnées en
  cache quand les nouvelles ne peuvent pas être récupérées.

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
